import type { Handle } from '@sveltejs/kit/hooks';

import { Auth } from '@slink/lib/auth/Auth';
import { Session } from '@slink/lib/auth/Session';

import { authRoutes } from '@slink/utils/url/routes/auth';

import { ApiRequestBuilder } from './ApiRequestBuilder';
import {
  TokenRefreshManager,
  type TokenRefreshResult,
} from './TokenRefreshManager';

type ApiOptions = {
  baseUrl: string;
  urlPrefix: string;
  registeredPaths: string[];
};

export const ApiProxy = (options: ApiOptions): Handle => {
  const tokenManager = TokenRefreshManager.getInstance();
  return async ({ event, resolve }) => {
    const { url, fetch, cookies, locals } = event;

    const sessionId = cookies.get('sessionId');
    const session = await Session.get(sessionId);
    locals.user = session?.user ?? null;

    const ended = async (): Promise<boolean> => {
      const currentId = cookies.get('sessionId');

      return currentId !== undefined && !(await Session.get(currentId));
    };

    const pathRegex = new RegExp(`^(${options.registeredPaths.join('|')})`);

    if (!pathRegex.test(url.pathname)) {
      const page = await resolve(event);
      const currentId = cookies.get('sessionId');

      if (currentId && currentId !== sessionId) {
        return page;
      }

      if (
        page.headers.has('set-cookie') &&
        ((await Session.retired(sessionId)) || (session && (await ended())))
      ) {
        page.headers.delete('set-cookie');
      }

      return page;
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

    const settle = async (response: Response): Promise<Response> => {
      if ((await Session.retired(sessionId)) || (await ended())) {
        return response;
      }

      return Auth.respond(response, locals.cookies);
    };

    const accessToken = session?.accessToken as string | undefined;
    const response = await makeRequest(accessToken);
    const refreshToken = cookies.get('refreshToken');

    if (response.status !== 401 || !sessionId) {
      return response;
    }

    if (!refreshToken) {
      locals.user = null;
      await Auth.logout({ cookies, cookieManager: locals.cookies, fetch });

      return settle(response);
    }

    let result: TokenRefreshResult;

    try {
      result = await tokenManager.handleTokenRefresh(sessionId, accessToken, {
        cookies,
        cookieManager: locals.cookies,
        fetch,
      });
    } catch (error) {
      console.warn('Token refresh failed:', error);

      locals.user = null;
      await Auth.logout({ cookies, cookieManager: locals.cookies, fetch });

      return settle(
        new Response(null, {
          status: 302,
          headers: { Location: authRoutes.login },
        }),
      );
    }

    if (!result.tokensRefreshed) {
      return makeRequest(result.accessToken);
    }

    try {
      return settle(await makeRequest(result.accessToken));
    } catch (error) {
      console.warn('Request failed after a token refresh:', error);

      return settle(
        Response.json({ message: 'Internal Error' }, { status: 500 }),
      );
    }
  };
};
