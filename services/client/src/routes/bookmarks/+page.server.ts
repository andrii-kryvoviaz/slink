import { signed } from '@slink/lib/server/auth';
import { first } from '@slink/lib/server/listing';
import * as listings from '@slink/lib/state/feed/listings';

import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ parent }) => {
  const user = await signed();
  const [, listing] = await Promise.all([parent(), first(listings.bookmarks)]);
  return { user, listing };
};
