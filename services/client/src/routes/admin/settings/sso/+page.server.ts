import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async ({
  parent,
  locals,
  depends,
  untrack,
}) => {
  depends('app:sso-providers');
  await untrack(() => parent());

  try {
    return { providers: await locals.api.oauth.list(), failed: false };
  } catch {
    return { providers: [], failed: true };
  }
};
