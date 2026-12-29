import { policies } from '@slink/lib/server/access/policies';
import { read } from '@slink/lib/server/listing';
import { unavailable } from '@slink/lib/state/core/access';
import * as listings from '@slink/lib/state/feed/listings';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

export const load: PageServerLoad = async ({ parent, locals, params, url }) => {
  let denied = false;
  function recover(cause: unknown) {
    if (unavailable(cause)) denied = true;
    return null;
  }

  const [{ user }, collection, listing] = await Promise.all([
    parent(),
    locals.api.collection.getById(params.id).catch(recover),
    read(listings.collection, params.id).catch(recover),
  ]);

  if (denied && locals.gateway.gated) {
    await locals.gateway.redirect(url.pathname + url.search);
  }

  return {
    user,
    collectionId: params.id,
    globalSettings: locals.globalSettings,
    denied,
    collection: denied ? null : collection,
    listing: denied ? null : listing,
  };
};
