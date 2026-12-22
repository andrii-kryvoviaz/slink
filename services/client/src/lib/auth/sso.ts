import { type RequestEvent, isRedirect, redirect } from '@sveltejs/kit';

import { reasons, restart } from '@slink/lib/auth/sso.language';
import { extractShortErrorMessage } from '@slink/lib/utils/error/extractErrorMessage';
import { t } from '@slink/lib/utils/i18n';

import { authRoutes } from '@slink/utils/url/routes/auth';

const timing = { verifier: 300 } as const;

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

export class SsoPkce {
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
    const name = await SsoPkce.name(event, state);

    event.locals.cookies.setCookie(name, verifier, {
      httpOnly: true,
      secure: SsoPkce.secure(event),
      maxAge: timing.verifier,
    });
  }

  public static async consume(
    event: RequestEvent,
    state: string,
  ): Promise<string | undefined> {
    const name = await SsoPkce.name(event, state);
    const verifier = event.locals.cookies.get(name);
    if (!verifier) {
      return undefined;
    }

    event.locals.cookies.deleteCookie(name, { secure: SsoPkce.secure(event) });
    return verifier;
  }

  private static secure({ url }: RequestEvent): boolean {
    return url.protocol === 'https:';
  }

  private static async name(
    event: RequestEvent,
    state: string,
  ): Promise<string> {
    const id = hex(await digest(state)).slice(0, 16);

    if (SsoPkce.secure(event)) {
      return `__Host-sso_verifier_${id}`;
    }

    return `sso_verifier_${id}`;
  }
}
