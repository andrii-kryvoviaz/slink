import type { Handle } from '@sveltejs/kit/hooks';

import { Auth } from '@slink/lib/auth/Auth';
import { Session } from '@slink/lib/auth/Session';

import { getResponseWithCookies } from '@slink/utils/http/cookie';
import { authRoutes } from '@slink/utils/url/routes/auth';

import { ApiRequestBuilder } from './ApiRequestBuilder';
import { TokenRefreshManager } from './TokenRefreshManager';

type ApiOptions = {
  baseUrl: string;
  urlPrefix: string;
  registeredPaths: string[];
};

export const ApiProxy = (options: ApiOptions): Handle => {
  const tokenManager = TokenRefreshManager.getInstance();
  return async ({ event, resolve }) => {
    const { url, fetch, cookies, locals } = event;
    const { globalSettings } = locals;

    const session = await Session.get(cookies.get('sessionId'));
    locals.user = session?.user ?? null;

    const pathRegex = new RegExp(`^(${options.registeredPaths.join('|')})`);

    if (!pathRegex.test(url.pathname)) {
      return resolve(event);
    }

    const requestBuilder = new ApiRequestBuilder(
      event,
      options.baseUrl,
      options.urlPrefix,
    );
    const proxyUrl = requestBuilder.buildProxyUrl();

    const makeRequest = async (accessToken?: string): Promise<Response> => {
      const requestOptions =
        await requestBuilder.buildRequestOptions(accessToken);
      return fetch(proxyUrl, requestOptions);
    };

    let response = await makeRequest(session?.accessToken as string);
    let authRefreshed = false;

    const sessionId = cookies.get('sessionId');
    const refreshToken = cookies.get('refreshToken');

    if (response.status === 401 && sessionId) {
      if (!refreshToken) {
        locals.user = null;
        await Auth.logout({ cookies, cookieManager: locals.cookies, fetch });

        return getResponseWithCookies({
          response,
          cookies,
          requireSsl: globalSettings?.access?.requireSsl ?? false,
          authRefreshed: true,
        });
      }

      try {
        const result = await tokenManager.handleTokenRefresh(
          sessionId,
          { cookies, cookieManager: locals.cookies, fetch },
          makeRequest,
        );
        response = result.response;
        authRefreshed = result.tokensRefreshed;
      } catch (error) {
        console.warn('Token refresh failed:', error);

        locals.user = null;
        await Auth.logout({ cookies, cookieManager: locals.cookies, fetch });

        return getResponseWithCookies({
          response: new Response(null, {
            status: 302,
            headers: { Location: authRoutes.login },
          }),
          cookies,
          requireSsl: globalSettings?.access?.requireSsl ?? false,
          authRefreshed: true,
        });
      }
    }

    return getResponseWithCookies({
      response,
      cookies,
      requireSsl: globalSettings?.access?.requireSsl ?? false,
      authRefreshed,
    });
  };
};
