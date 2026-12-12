import { first } from '@slink/lib/server/listing';
import * as listings from '@slink/lib/state/feed/listings';

import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ parent }) => {
  const [, listing] = await Promise.all([
    parent(),
    first(listings.notifications, 'all'),
  ]);
  return { listing };
};
