// Lookup shared by read-only channel adapters. Only return public schedule data.
export async function availability(env, { id, date, party_size }) {
  const url = new URL(env.TFBC_BASE_URL.replace(/\/$/, '') + '/availability');
  if (url.protocol !== 'https:' || !env.TFBC_API_KEY) throw new Error('Missing configuration');
  url.search = new URLSearchParams({ type: 'tour', id, date, party_size });
  const result = await fetch(url, {
    headers: { 'X-TFBC-Api-Key': env.TFBC_API_KEY },
    redirect: 'error', signal: AbortSignal.timeout(5000)
  });
  if (!result.ok) throw new Error('TourFlow unavailable');
  const { availability: slots } = await result.json();
  if (!Array.isArray(slots)) throw new Error('Invalid schedules');
  return slots.map(slot => {
    if (typeof slot.fits_party !== 'boolean' || !['group','person'].includes(slot.capacity_unit)) {
      throw new Error('TourFlow 5.13.22 required');
    }
    const { id, time_start, time_end, capacity_unit, slots_remaining, fits_party } = slot;
    return { id, time_start, time_end, capacity_unit, slots_remaining, fits_party };
  });
}
