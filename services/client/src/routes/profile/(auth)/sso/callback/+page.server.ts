import { redirect } from '@sveltejs/kit';

import { SsoError, SsoLink, SsoPkce, SsoSession } from '@slink/lib/auth/sso';
import { policies } from '@slink/lib/server/access/policies';
import { localize } from '@slink/lib/utils/i18n';

import { ssoRoutes } from '@slink/utils/url/routes/sso';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

export const load: PageServerLoad = async (event) => {
  const { url, locals } = event;

  const code = url.searchParams.get('code');
  const state = url.searchParams.get('state');
  const error = url.searchParams.get('error');

  let verifier: string | undefined;
  if (state) {
    verifier = await SsoPkce.consume(event, state);
  }

  if (error) {
    SsoError.redirect(event, SsoError.reason(error));
  }

  if (!code || !state || !verifier) {
    SsoError.redirect(
      event,
      localize('Sign-in could not be completed. Please start again.'),
    );
  }

  try {
    const response = await locals.api.sso.token({
      code,
      state,
      code_verifier: verifier,
      iss: url.searchParams.get('iss'),
    });

    if ('link_required' in response) {
      const id = await SsoLink.store(event, state, response);
      redirect(302, ssoRoutes.link(id));
    }

    await SsoSession.open(event, response);
  } catch (e) {
    SsoError.handle(event, e);
  }
};
