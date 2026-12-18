import { createHmac } from 'node:crypto';
import assert from 'node:assert/strict';
import worker, { reply } from '../tourflow-bot-connector/whatsapp/index.mjs';
const url = 'https://worker.invalid/webhook';
const seen = new Set();
const env = {
  APP_SECRET: 'fake', VERIFY_TOKEN: 'verify', PHONE_ID: '123', ACCESS_TOKEN: 'test', GRAPH_VERSION: 'v1.0',
  TFBC_BASE_URL: 'https://site.invalid/wp-json/tfbc/v1', TFBC_API_KEY: 'test',
  DB: { prepare: () => ({ run() {}, bind: id => ({run() {
    const changes = seen.has(id) ? 0 : 1;
    seen.add(id);
    return {meta:{changes}};
  }}) }) }
};
let sent = 0, lookups = 0;
global.fetch = async (target, init) => {
  if (typeof target === 'string') {
    assert.equal(target, 'https://graph.facebook.com/v1.0/123/messages');
    const { text } = JSON.parse(init.body);
    assert.match(text.body, /10:30/);
    assert.doesNotMatch(text.body, /12:30/);
    sent++;
    return Response.json({});
  }
  assert.equal(target.searchParams.get('party_size'),'4');
  lookups++;
  return Response.json({availability:[true,false].map((fits_party,i)=>({
    capacity_unit:'person',time_start:i?'12:30':'10:30',fits_party
  }))});
};
const post = (sig, phone='123') => {
  const body = JSON.stringify({object:'whatsapp_business_account', entry:[{changes:[{field:'messages', value:{
    metadata:{phone_number_id:phone}, messages:[{type:'text',id:'1',from:'12025550100',
      timestamp:Math.floor(Date.now()/1000),text:{body:'PLAZAS 5 2027-06-15 4'}}]
  }}]}]});
  return worker.fetch(new Request(url,{method:'POST',body,headers:{
    'x-hub-signature-256':'sha256='+createHmac('sha256',sig).update(body).digest('hex')
  }}),env);
};
assert.equal(await (await worker.fetch(new Request(url+'?hub.mode=subscribe&hub.verify_token=verify&hub.challenge=abc'),env)).text(),'abc');
assert.equal((await post('bad')).status,403);
await post('fake','999');
assert.match(await reply(env,'PLAZAS 5 2027-02-31 4'),/Ejemplo/);
assert.equal(lookups,0);
assert.equal((await post('fake')).status,200);
assert.equal(sent,0);
env.SEND_ENABLED='true';
for (let i=0;i<2;i++) assert.equal((await post('fake')).status,200);
assert.equal(sent,1);
console.log('OK WhatsApp');
