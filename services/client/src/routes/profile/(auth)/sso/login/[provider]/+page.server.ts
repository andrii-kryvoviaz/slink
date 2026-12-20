import { redirect } from '@sveltejs/kit';

import { SsoError, SsoPkce } from '@slink/lib/auth/sso';

import type { PageServerLoad } from './$types';

export const load: PageServerLoad = async (event) => {
  const { params, locals } = event;

  try {
    const { verifier, challenge } = await SsoPkce.pair();
    const { authorizationUrl, state } = await locals.api.sso.authorize({
      provider: params.provider,
      code_challenge: challenge,
    });
    await SsoPkce.store(event, state, verifier);
    redirect(302, authorizationUrl, { external: true });
  } catch (e) {
    SsoError.handle(event, e);
  }
};
