import { signed } from '@slink/lib/server/auth';
import { first } from '@slink/lib/server/listing';
import { tagFilter } from '@slink/lib/state/core/url/tag';
import * as listings from '@slink/lib/state/feed/listings';

import { graceful } from '@slink/utils/async/graceful';

import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({
  parent,
  locals,
  url,
  untrack,
}) => {
  const user = await signed();
  const filter = untrack(() => tagFilter.read(url));
  const [, selectedTags, listing] = await Promise.all([
    parent(),
    graceful(() => locals.api.tag.getByIds(filter.tagIds), []),
    first(listings.history, filter),
  ]);
  return { user, listing, filter, selectedTags };
};
