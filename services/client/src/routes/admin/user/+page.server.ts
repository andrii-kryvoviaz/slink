import { first } from '@slink/lib/server/listing';
import * as listings from '@slink/lib/state/feed/listings';

import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ parent }) => {
  await parent();
  const listing = await first(listings.users);
  return { listing };
};
