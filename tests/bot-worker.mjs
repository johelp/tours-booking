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
