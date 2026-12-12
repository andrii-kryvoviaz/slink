import { signed } from '@slink/lib/server/auth';
import { first } from '@slink/lib/server/listing';
import * as listings from '@slink/lib/state/feed/listings';

import { urlParamUtils } from '@slink/utils/url';

import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({
  parent,
  locals,
  url,
  untrack,
}) => {
  const user = await signed();
  const term = untrack(() => urlParamUtils.term(url));
  const mode = locals.settings.tags.viewMode;
  const [, listing] = await Promise.all([
    parent(),
    first(listings.tags, { search: term, mode }),
  ]);
  return { user, listing, term, mode };
};
