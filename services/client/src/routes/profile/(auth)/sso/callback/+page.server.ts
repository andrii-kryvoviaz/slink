import { redirect } from '@sveltejs/kit';

import { Auth } from '@slink/lib/auth/Auth';
import { SsoError, SsoPkce } from '@slink/lib/auth/sso';
import { policies } from '@slink/lib/server/access/policies';
import { localize } from '@slink/lib/utils/i18n';

import type { PageServerLoad } from './$types';

export const _access = policies.open;

export const load: PageServerLoad = async (event) => {
  const { url, locals, cookies, fetch } = event;

  const code = url.searchParams.get('code');
  const state = url.searchParams.get('state');
  const error = url.searchParams.get('error');
  const errorDescription = url.searchParams.get('error_description');

  let verifier: string | undefined;
  if (state) {
    verifier = await SsoPkce.consume(event, state);
  }

  if (error) {
    SsoError.redirect(event, errorDescription || error);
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

    if ('approval_required' in response) {
      locals.cookies.setCookie('createdUserId', response.userId);
      redirect(302, '/profile/awaiting-approval');
    }

    const { access_token, refresh_token } = response;

    await Auth.loginWithTokens(
      { accessToken: access_token, refreshToken: refresh_token },
      { cookies, cookieManager: locals.cookies, fetch },
    );
  } catch (e) {
    SsoError.handle(event, e);
  }

  redirect(302, '/');
};
