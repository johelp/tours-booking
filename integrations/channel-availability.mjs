// Internal format only. Never return customer data or publish stock to a marketplace.
export async function channelAvailability(base, mappings, request) {
  const { channel, product, option, date, party_size } = request;
  if (!channel || !product || !option || !Number.isSafeInteger(party_size) || party_size < 1 ||
      !/^\d{4}-\d{2}-\d{2}$/.test(date) || !Number.isFinite(Date.parse(date)) ||
      new Date(date).toISOString().slice(0,10) !== date) throw new Error('Invalid request');
  const matches = mappings.filter(m => m.channel === channel && m.product === product && m.option === option);
  if (matches.length !== 1) throw new Error('Missing or ambiguous mapping');
  const {tour_id, schedule_id, requires_equipment} = matches[0];
  if (![tour_id,schedule_id].every(n => Number.isSafeInteger(n) && n > 0)) throw new Error('Invalid mapping');
  const url = new URL(base.replace(/\/$/,'') + '/availability/day');
  if (url.protocol !== 'https:') throw new Error('HTTPS required');
  url.search = new URLSearchParams({tour_id,date,party_size});
  const response = await fetch(url,{redirect:'error',cache:'no-store',signal:AbortSignal.timeout(5000)});
  if (!response.ok) throw new Error('Availability unavailable');
  const slots = await response.json();
  const slot = slots.find(s => s.id === schedule_id);
  if (!slot || typeof slot.fits_party !== 'boolean') throw new Error('Schedule unavailable');
  return {
    channel, product, option, date, tour_id, schedule_id,
    time_start: slot.time_start, capacity_unit: slot.capacity_unit,
    fits_party: slot.fits_party,
    status: !slot.fits_party ? 'insufficient_capacity' :
      requires_equipment === false ? 'capacity_only' : 'equipment_unverified'
  };
}
