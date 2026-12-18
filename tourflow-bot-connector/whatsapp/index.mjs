import { availability } from './availability.mjs';

const encode = value => new TextEncoder().encode(value);

async function authentic(request, raw, secret) {
  const signature = request.headers.get('x-hub-signature-256') || '';
  if (!secret || !/^sha256=[a-f0-9]{64}$/.test(signature)) return false;
  const bytes = Uint8Array.from(signature.slice(7).match(/../g), hex => parseInt(hex, 16));
  const key = await crypto.subtle.importKey('raw', encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['verify']);
  return crypto.subtle.verify('HMAC', key, bytes, raw);
}

export async function reply(env, text) {
  const match = /^plazas\s+([1-9]\d{0,8})\s+(\d{4}-\d{2}-\d{2})\s+([1-9]\d?)$/i.exec(text.trim());
  if (!match || !Number.isFinite(Date.parse(match[2])) || new Date(match[2]).toISOString().slice(0,10) !== match[2]) {
    return 'Escribe PLAZAS, número de actividad, fecha y personas. Ejemplo: PLAZAS 12 2027-06-15 4';
  }
  const [, id, date, party_size] = match;
  const slots = await availability(env, { id, date, party_size });
  if (!slots.length) return 'No encuentro horarios. Comprueba el número de actividad y la fecha.';
  const times = slots.filter(s => s.fits_party).map(s => s.time_start.slice(0,5));
  if (!times.length) return 'No hay horarios con cupo para ese grupo en la fecha indicada.';
  return 'Actividad ' + id + ' · ' + date + ' · ' + party_size + ' personas\nHorarios con cupo: ' +
    times.join(', ') + '.\nConsulta orientativa. No reserva plazas ni confirma material.';
}

export default {
  async fetch(request, env) {
    const { pathname, searchParams } = new URL(request.url);
    if (pathname !== '/webhook') return new Response(null, { status: 404 });
    if (request.method === 'GET') {
      if (!env.VERIFY_TOKEN || searchParams.get('hub.mode') !== 'subscribe' ||
          searchParams.get('hub.verify_token') !== env.VERIFY_TOKEN) return new Response(null, { status: 403 });
      return new Response(searchParams.get('hub.challenge'), { headers: { 'Content-Type': 'text/plain' } });
    }
    if (request.method !== 'POST') return new Response(null, { status: 405 });
    const raw = await request.arrayBuffer();
    if (!await authentic(request, raw, env.APP_SECRET)) return new Response(null, { status: 403 });
    let payload;
    try { payload = JSON.parse(new TextDecoder().decode(raw)); }
    catch { return new Response(null, { status: 400 }); }
    if (payload.object !== 'whatsapp_business_account' || !env.PHONE_ID) return new Response(null, { status: 400 });
    try {
      for (const entry of payload.entry || []) for (const change of entry.changes || []) {
        const value = change.value;
        if (change.field !== 'messages' || value?.metadata?.phone_number_id !== env.PHONE_ID) continue;
        for (const message of value.messages || []) {
          if (message.type !== 'text' || !message.id || !/^\d{6,15}$/.test(message.from)) continue;
          if (Math.abs(Date.now()/1000 - Number(message.timestamp)) <= 3600) {
            const body = await reply(env, message.text.body);
            if (env.SEND_ENABLED !== 'true') continue;
            if (!env.ACCESS_TOKEN || !/^v\d+\.\d+$/.test(env.GRAPH_VERSION)) throw new Error('Missing configuration');
            // Claim before sending. Never repeat an ambiguous delivery automatically.
            const digest = await crypto.subtle.digest('SHA-256', encode(message.id));
            const id = Array.from(new Uint8Array(digest)).join('-');
            await env.DB.prepare('DELETE FROM receipts WHERE created < unixepoch()-86400').run();
            const claim = await env.DB.prepare('INSERT OR IGNORE INTO receipts(id) VALUES (?)').bind(id).run();
            if (!claim.meta.changes) continue;
            const sent = await fetch('https://graph.facebook.com/' + env.GRAPH_VERSION + '/' + env.PHONE_ID + '/messages', {
              method: 'POST', redirect: 'error', signal: AbortSignal.timeout(5000),
              headers: { Authorization: 'Bearer ' + env.ACCESS_TOKEN, 'Content-Type': 'application/json' },
              body: JSON.stringify({ messaging_product: 'whatsapp', to: message.from, type: 'text', text: { body } })
            });
            if (!sent.ok) throw new Error('Delivery failed');
          }
        }
      }
    } catch { return new Response(null, { status: 503 }); }
    return new Response('OK');
  }
};
