import { policies } from '@slink/lib/server/access/policies';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

export const load: PageServerLoad = async ({ locals, url }) => {
  if (locals.gateway.gated && url.pathname.startsWith('/collection/')) {
    await locals.gateway.redirect(url.pathname + url.search);
  }
};
