import assert from 'node:assert/strict';
import worker from '../tourflow-bot-connector/mcp-server/src/index.js';
const env = { MCP_TOKEN: 'test', TFBC_API_KEY: 'example', TFBC_BASE_URL: 'https://example.invalid/wp-json/tfbc/v1' };
let calls = 0;
global.fetch = async (url, init) => {
  calls++;
  assert.equal(url.searchParams.get('lang'), 'es');
  assert.equal(init.redirect, 'error');
  return Response.json([]);
};
const call = (name, args, config = env, token = 'test') => worker.fetch(new Request('https://example.invalid', {
  method:'POST', headers:{ Authorization: 'Bearer '+token },
  body:JSON.stringify({id:1, method:'tools/call', params:{name, arguments:args}})
}), config);
assert.equal((await call('list_catalog', {}, {...env,MCP_TOKEN:undefined}, 'undefined')).status,503);
assert.equal((await call('list_catalog', {}, env, 'wrong')).status,401);
assert.equal((await (await call('create_pending_booking',{terms_accepted:'true',policy_accepted:true})).json()).result.isError,true);
assert.equal(calls,0);
await call('list_catalog',{lang:'es'});
assert.equal(calls,1);
console.log('OK MCP');
const addons = [{id:12,qty:2}];
global.fetch = async (url, init) => {
  if (init.method === 'POST') assert.deepEqual(JSON.parse(init.body).addons, addons);
  else assert.equal(url.searchParams.get('party_size'),'4');
  calls++;
  return Response.json({});
};
await call('quote_tour',{addons});
await call('create_pending_booking',{addons,terms_accepted:true,policy_accepted:true});
await call('check_availability',{party_size:4});
assert.equal(calls,4);
const equipment = {'demo-double':2,'demo-single':1};
global.fetch = async (url, init) => {
  assert.deepEqual(JSON.parse(init.body).equipment,equipment);
  assert.equal(JSON.parse(init.body).schedule_id,12);
  return Response.json({});
};
for (const tool of ['quote_tour','create_pending_booking']) {
  const response=await call(tool,{equipment,schedule_id:12,terms_accepted:true,policy_accepted:true});
  assert.equal((await response.json()).result.isError,false);
}
