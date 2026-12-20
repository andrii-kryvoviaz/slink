import { policies } from '@slink/lib/server/access/policies';
import { first } from '@slink/lib/server/listing';
import { searchFilter } from '@slink/lib/state/core/url/search';
import * as listings from '@slink/lib/state/feed/listings';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

export const load: PageServerLoad = async ({
  parent,
  locals,
  url,
  untrack,
}) => {
  const { user } = locals;
  const filter = untrack(() => searchFilter.read(url));
  const [, listing] = await Promise.all([
    parent(),
    first(listings.explore, filter),
  ]);
  return { user, listing, filter, globalSettings: locals.globalSettings };
};
