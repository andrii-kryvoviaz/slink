import type { Cookies } from '@sveltejs/kit';

import { type ApiClientType, createApiClient } from '@slink/api/Client';
import type { LoginResponse } from '@slink/api/Response/Auth/LoginResponse';

import type { CookieManager } from '@slink/lib/auth/CookieManager';
import { Session, persistent } from '@slink/lib/auth/Session';
import type { TokenPair } from '@slink/lib/auth/Type/TokenPair';
import { parseJwt } from '@slink/lib/auth/parseJwt';
import { relay } from '@slink/lib/server/relay';
import { reset } from '@slink/lib/settings/SettingsPolicy';

type Credentials = {
  username: string;
  password: string;
};

type AuthDependencies = {
  cookies: Cookies;
  cookieManager: CookieManager;
  fetch: typeof fetch;
};

export class Auth {
  private constructor() {}

  private static async _createSession(
    {
      accessToken,
      refreshToken,
      cookies,
      cookieManager,
    }: TokenPair & Omit<AuthDependencies, 'fetch'>,
    api: Pick<ApiClientType, 'user'>,
  ) {
    cookieManager.setCookie('refreshToken', refreshToken, persistent());

    const response = await api.user.getCurrentUser(accessToken);
    const claims = parseJwt<{ roles: string[] }>(accessToken);

    const user = {
      id: response.id,
      email: response.email,
      displayName: response.displayName,
      username: response.username,
      roles: claims.roles,
    };

    const sessionId = await Session.create(cookies, cookieManager);
    await Session.set(sessionId, { user, accessToken, refreshToken });

    return user;
  }

  private static async _renew(
    { accessToken, refreshToken }: TokenPair,
    { cookies, cookieManager }: Omit<AuthDependencies, 'fetch'>,
  ) {
    cookieManager.setCookie('refreshToken', refreshToken, persistent());

    const sessionId = await Session.create(cookies, cookieManager);
    await Session.set(sessionId, { accessToken, refreshToken });
  }

  private static async _revoke(
    api: Pick<ApiClientType, 'auth'>,
    refreshToken: string,
  ) {
    try {
      await api.auth.logout(refreshToken);
    } catch {
      console.warn('Refresh token has already been invalidated');
    }
  }

  public static async replace(
    issue: () => Promise<LoginResponse>,
    { cookies, cookieManager }: Omit<AuthDependencies, 'fetch'>,
  ) {
    const session = await Session.get(cookies.get('sessionId'));
    const { access_token, refresh_token } = await issue();
    await Session.rotate(cookies, cookieManager, session);

    await this._renew(
      { accessToken: access_token, refreshToken: refresh_token },
      { cookies, cookieManager },
    );
  }

  public static async loginWithTokens(
    { accessToken, refreshToken }: TokenPair,
    { cookies, cookieManager, fetch }: AuthDependencies,
  ) {
    const api = createApiClient(fetch);

    await Session.destroy(cookies, cookieManager);

    const user = await this._createSession(
      { accessToken, refreshToken, cookies, cookieManager },
      api,
    );

    reset(cookieManager);
    cookieManager.deleteCookie('createdUserId');

    return user;
  }

  public static async login(
    { username, password }: Credentials,
    { cookies, cookieManager, fetch }: AuthDependencies,
  ) {
    const api = createApiClient(fetch);
    const { access_token, refresh_token } = await api.auth.login(
      username,
      password,
    );

    return this.loginWithTokens(
      { accessToken: access_token, refreshToken: refresh_token },
      { cookies, cookieManager, fetch },
    );
  }

  public static async refresh({
    cookies,
    cookieManager,
    fetch,
  }: AuthDependencies): Promise<TokenPair | undefined> {
    const api = createApiClient(fetch);

    const sessionId = cookies.get('sessionId');
    const session = await Session.get(sessionId);
    const refreshToken = session?.refreshToken ?? cookies.get('refreshToken');

    if (!refreshToken) {
      return;
    }

    try {
      const response = await api.auth.refresh(refreshToken);
      const { access_token, refresh_token } = response;

      if (session && !(await Session.get(sessionId))) {
        await this._revoke(api, refresh_token);
        return;
      }

      await this._renew(
        { accessToken: access_token, refreshToken: refresh_token },
        { cookies, cookieManager },
      );

      return {
        accessToken: access_token,
        refreshToken: refresh_token,
      };
    } catch {
      await Auth.logout({ cookies, cookieManager, fetch });
      return;
    }
  }

  public static async logout({
    cookies,
    cookieManager,
    fetch,
  }: AuthDependencies) {
    const sessionId = cookies.get('sessionId');
    const session = await Session.get(sessionId);
    const refreshToken = session?.refreshToken ?? cookies.get('refreshToken');

    reset(cookieManager);

    if (!refreshToken && !sessionId) {
      return;
    }

    cookieManager.deleteCookie('refreshToken');

    if (sessionId) {
      await Session.destroy(cookies, cookieManager);
    }

    if (!refreshToken) {
      return;
    }

    await this._revoke(createApiClient(fetch), refreshToken);
  }

  public static respond(
    response: Response,
    cookieManager: CookieManager,
  ): Response {
    const headers = new Headers(response.headers);

    for (const name of ['refreshToken', 'sessionId']) {
      const value = cookieManager.get(name);

      if (value) {
        headers.append(
          'Set-Cookie',
          cookieManager.serialize(name, value, persistent()),
        );
      } else {
        headers.append(
          'Set-Cookie',
          cookieManager.serialize(name, '', persistent(0)),
        );
      }
    }

    headers.append('x-auth-refreshed', 'true');
    headers.set('Cache-Control', 'private, no-store');

    return new Response(relay(response), {
      status: response.status,
      headers,
    });
  }
}
