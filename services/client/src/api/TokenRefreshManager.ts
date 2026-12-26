import type { Cookies } from '@sveltejs/kit';

import { Auth } from '@slink/lib/auth/Auth';
import type { CookieManager } from '@slink/lib/auth/CookieManager';
import { Session } from '@slink/lib/auth/Session';

import { TokenRefreshError, handleApiError } from './ApiError';

type RefreshContext = {
  cookies: Cookies;
  cookieManager: CookieManager;
  fetch: typeof fetch;
};

export type TokenRefreshResult = {
  accessToken: string;
  tokensRefreshed: boolean;
};

export class TokenRefreshManager {
  private static instance: TokenRefreshManager;

  private refreshPromises = new Map<string, Promise<string>>();

  private constructor() {}

  public static getInstance(): TokenRefreshManager {
    if (!this.instance) {
      this.instance = new TokenRefreshManager();
    }
    return this.instance;
  }

  public async handleTokenRefresh(
    sessionId: string,
    usedToken: string | undefined,
    context: RefreshContext,
  ): Promise<TokenRefreshResult> {
    const running = this.refreshPromises.get(sessionId);
    const session = await Session.get(sessionId);
    const shared = running ?? this.refreshPromises.get(sessionId);

    if (shared) {
      return { accessToken: await shared, tokensRefreshed: false };
    }

    const currentToken = session?.accessToken as string | undefined;

    if (currentToken && currentToken !== usedToken) {
      return { accessToken: currentToken, tokensRefreshed: false };
    }

    const refreshPromise = this.refresh(sessionId, context);
    this.refreshPromises.set(sessionId, refreshPromise);

    return { accessToken: await refreshPromise, tokensRefreshed: true };
  }

  private async refresh(
    sessionId: string,
    context: RefreshContext,
  ): Promise<string> {
    try {
      const tokens = await Auth.refresh(context);

      if (!tokens) {
        throw new TokenRefreshError('Failed to refresh access token');
      }

      return tokens.accessToken;
    } catch (error) {
      throw handleApiError(error);
    } finally {
      this.refreshPromises.delete(sessionId);
    }
  }
}
