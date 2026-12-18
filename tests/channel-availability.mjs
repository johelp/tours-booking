import { channelAvailability } from '../integrations/channel-availability.mjs';
import assert from 'node:assert/strict';
const base='https://example.invalid/wp-json/amir/v1';
const mappings=['viator','getyourguide','tripadvisor'].map(channel=>({
  channel,product:'T1',option:'AM',tour_id:5,schedule_id:2,requires_equipment:true
}));
global.fetch=async url=>{
  assert.equal(url.searchParams.get('tour_id'),'5');
  return Response.json([{id:1,fits_party:true},{id:2,fits_party:+url.searchParams.get('party_size')<=3}]);
};
for (const {channel} of mappings) {
  const query={channel,product:'T1',option:'AM',date:'2027-06-15',party_size:3};
  assert.equal((await channelAvailability(base,mappings,query)).status,'equipment_unverified');
  assert.equal((await channelAvailability(base,mappings,{...query,party_size:4})).status,'insufficient_capacity');
  await assert.rejects(channelAvailability(base,mappings.concat(mappings),query));
  await assert.rejects(channelAvailability(base,mappings,{...query,option:'PM'}));
}
console.log('OK channel mapping');
