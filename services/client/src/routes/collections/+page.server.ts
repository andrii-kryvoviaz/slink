import { signed } from '@slink/lib/server/auth';
import { first } from '@slink/lib/server/listing';
import * as listings from '@slink/lib/state/feed/listings';

import { urlParamUtils } from '@slink/utils/url';

import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({ parent, url, untrack }) => {
  const user = await signed();
  const term = untrack(() => urlParamUtils.term(url));
  const [, listing] = await Promise.all([
    parent(),
    first(listings.collections, term),
  ]);
  return { user, listing, term };
};
