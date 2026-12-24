import type { Cookies } from '@sveltejs/kit';

import { browser } from '$app/env';
import { SESSION_TTL_SECONDS } from '$app/env/private';

import type {
  CookieManager,
  CookieOptions,
} from '@slink/lib/auth/CookieManager';
import { RedisSessionProvider } from '@slink/lib/auth/SessionProvider/RedisSessionProvider';
import type { SessionProviderInterface } from '@slink/lib/auth/SessionProvider/SessionProviderInterface';
import type { User } from '@slink/lib/auth/Type/User';

type SessionItem = {
  data: SessionData;
  expires: number;
};

type SessionData = {
  user: User | null;
  refreshToken?: string;
} & Record<string, unknown>;

const timing = { retired: 60 } as const;

export const persistent = (
  maxAge = Number(SESSION_TTL_SECONDS),
): CookieOptions => ({ maxAge, httpOnly: true });

const retiredKey = (sessionId: string) => `retired:${sessionId}`;

class SessionManager {
  private static _instance: SessionManager;

  public static get instance() {
    if (browser)
      throw new Error('SessionManager is not available in the browser');

    return this._instance ?? (this._instance = new SessionManager());
  }

  private _provider: SessionProviderInterface =
    null as unknown as SessionProviderInterface;

  public setProvider(provider: SessionProviderInterface) {
    this._provider = provider;

    return this;
  }

  public async create(
    cookies: Cookies,
    cookieManager: CookieManager,
    ttl: number | null = null,
  ): Promise<string> {
    const existingSessionId = cookies.get('sessionId');

    if (existingSessionId) {
      const session = await this._provider.get<SessionItem>(existingSessionId);

      if (session) {
        return existingSessionId;
      } else {
        await this.destroy(cookies, cookieManager);
      }
    }

    const sessionId = crypto.randomUUID();

    const lifetime = ttl ?? Number(SESSION_TTL_SECONDS);

    await this._provider.create(sessionId, lifetime);

    cookieManager.setCookie('sessionId', sessionId, persistent(lifetime));

    return sessionId;
  }

  public async get(
    sessionId: string | undefined,
  ): Promise<SessionData | undefined> {
    if (!sessionId) return;

    const session = await this._provider.get<SessionItem>(sessionId);

    if (!session) return;

    if (session && session.expires && session.expires < Date.now()) {
      await this._provider.destroy(sessionId);
      return;
    }

    return session.data;
  }

  public async set(
    sessionId: string | undefined,
    data: Partial<SessionData>,
    ttl: number | null = null,
  ) {
    if (!sessionId) return;

    const session = await this._provider.get<SessionItem>(sessionId);

    if (!session) return;

    session.data = { ...session.data, ...data };

    await this._provider.set(
      sessionId,
      session,
      ttl ?? Number(SESSION_TTL_SECONDS),
    );
  }

  public async retired(sessionId: string | undefined): Promise<boolean> {
    if (!sessionId) return false;

    return (await this._provider.get<true>(retiredKey(sessionId))) ?? false;
  }

  public async rotate(
    cookies: Cookies,
    cookieManager: CookieManager,
    data: Partial<SessionData> = {},
  ) {
    const retiredId = cookies.get('sessionId');

    if (retiredId) {
      await this._provider.set(retiredKey(retiredId), true, timing.retired);
    }

    await this.destroy(cookies, cookieManager);
    const sessionId = await this.create(cookies, cookieManager);
    await this.set(sessionId, data);
  }

  public async destroy(cookies: Cookies, cookieManager: CookieManager) {
    const sessionId = cookies.get('sessionId');

    if (!sessionId) return;

    cookieManager.deleteCookie('sessionId');

    await this._provider.destroy(sessionId);
  }
}

const provider = await RedisSessionProvider.createClient();

export const Session = SessionManager.instance.setProvider(provider);
