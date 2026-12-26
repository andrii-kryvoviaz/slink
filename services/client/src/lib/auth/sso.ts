import { type RequestEvent, isRedirect, redirect } from '@sveltejs/kit';
import { z } from 'zod';

import type { SsoSessionResponse } from '@slink/api/Resources/SsoResource';

import { Auth } from '@slink/lib/auth/Auth';
import { reasons, restart } from '@slink/lib/auth/sso.language';
import { extractShortErrorMessage } from '@slink/lib/utils/error/extractErrorMessage';
import { t } from '@slink/lib/utils/i18n';

import { tryJson } from '@slink/utils/string/json';
import { authRoutes } from '@slink/utils/url/routes/auth';

const timing = { verifier: 300, link: 300 } as const;

const pendingLink = z.object({ token: z.string(), email: z.string() });

type PendingLink = z.infer<typeof pendingLink>;

function secure({ url }: RequestEvent): boolean {
  return url.protocol === 'https:';
}

async function digest(value: string): Promise<Uint8Array> {
  const data = new TextEncoder().encode(value);

  return new Uint8Array(await crypto.subtle.digest('SHA-256', data));
}

function hex(bytes: Uint8Array): string {
  return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join(
    '',
  );
}

function base64url(bytes: Uint8Array): string {
  return btoa(String.fromCharCode(...bytes))
    .replaceAll('+', '-')
    .replaceAll('/', '_')
    .replace(/=+$/, '');
}

export class SsoError {
  private static readonly COOKIE_NAME = 'sso_error';

  private constructor() {}

  public static redirect({ locals }: RequestEvent, message: string): never {
    if (locals.user) {
      redirect(302, '/');
    }

    locals.cookies.setCookie(SsoError.COOKIE_NAME, message, {
      httpOnly: true,
    });

    redirect(302, authRoutes.login);
  }

  public static reason(code: string): string {
    if (Object.hasOwn(reasons, code)) {
      return reasons[code as keyof typeof reasons]();
    }

    return restart();
  }

  public static consume({ cookies, locals }: RequestEvent): string | null {
    const value = cookies.get(SsoError.COOKIE_NAME);
    if (!value) {
      return null;
    }

    locals.cookies.deleteCookie(SsoError.COOKIE_NAME);
    return value;
  }

  public static handle(event: RequestEvent, e: unknown): never {
    if (isRedirect(e)) {
      throw e;
    }

    let err: Error;
    if (e instanceof Error) {
      err = e;
    } else {
      err = new Error('An unexpected error occurred');
    }

    SsoError.redirect(event, t(extractShortErrorMessage(err)));
  }
}

class SsoCookie {
  constructor(
    private readonly _prefix: string,
    private readonly _maxAge: number,
  ) {}

  public static async id(state: string): Promise<string> {
    return hex(await digest(state)).slice(0, 16);
  }

  public set(event: RequestEvent, id: string, value: string): void {
    event.locals.cookies.setCookie(this._name(event, id), value, {
      httpOnly: true,
      secure: secure(event),
      maxAge: this._maxAge,
    });
  }

  public get(event: RequestEvent, id: string): string | undefined {
    return event.locals.cookies.get(this._name(event, id));
  }

  public delete(event: RequestEvent, id: string): void {
    event.locals.cookies.deleteCookie(this._name(event, id), {
      secure: secure(event),
    });
  }

  private _name(event: RequestEvent, id: string): string {
    const name = `${this._prefix}_${id}`;
    if (secure(event)) {
      return `__Host-${name}`;
    }

    return name;
  }
}

export class SsoPkce {
  private static readonly _cookie = new SsoCookie(
    'sso_verifier',
    timing.verifier,
  );

  private constructor() {}

  public static async pair(): Promise<{ verifier: string; challenge: string }> {
    const verifier = hex(crypto.getRandomValues(new Uint8Array(32)));
    const challenge = base64url(await digest(verifier));

    return { verifier, challenge };
  }

  public static async store(
    event: RequestEvent,
    state: string,
    verifier: string,
  ): Promise<void> {
    SsoPkce._cookie.set(event, await SsoCookie.id(state), verifier);
  }

  public static async consume(
    event: RequestEvent,
    state: string,
  ): Promise<string | undefined> {
    const id = await SsoCookie.id(state);
    const verifier = SsoPkce._cookie.get(event, id);
    if (!verifier) {
      return undefined;
    }

    SsoPkce._cookie.delete(event, id);
    return verifier;
  }
}

export class SsoLink {
  private static readonly _cookie = new SsoCookie('sso_link', timing.link);

  private constructor() {}

  public static async store(
    event: RequestEvent,
    state: string,
    { token, email }: PendingLink,
  ): Promise<string> {
    const id = await SsoCookie.id(state);
    SsoLink._cookie.set(event, id, JSON.stringify({ token, email }));

    return id;
  }

  public static read(event: RequestEvent, id: string): PendingLink | undefined {
    const value = SsoLink._cookie.get(event, id);
    if (!value) {
      return undefined;
    }

    return pendingLink.safeParse(tryJson(value)).data;
  }

  public static clear(event: RequestEvent, id: string): void {
    SsoLink._cookie.delete(event, id);
  }
}

export class SsoSession {
  private constructor() {}

  public static async open(
    { locals, cookies, fetch }: RequestEvent,
    response: SsoSessionResponse,
  ): Promise<never> {
    if ('approval_required' in response) {
      locals.cookies.setCookie('createdUserId', response.userId);
      redirect(302, '/profile/awaiting-approval');
    }

    const { access_token, refresh_token } = response;

    await Auth.loginWithTokens(
      { accessToken: access_token, refreshToken: refresh_token },
      { cookies, cookieManager: locals.cookies, fetch },
    );

    redirect(302, locals.gateway.origin());
  }
}
