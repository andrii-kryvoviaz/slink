import { type RequestEvent, redirect } from '@sveltejs/kit';

import type { SsoProvider } from '@slink/api/Resources/SsoResource';

import { graceful } from '@slink/utils/async/graceful';
import { authRoutes } from '@slink/utils/url/routes/auth';
import { ssoRoutes } from '@slink/utils/url/routes/sso';

const timing = { origin: 600 } as const;

export class Gateway {
  private static readonly _cookie = 'login_origin';

  private _providers: Promise<SsoProvider[]> | undefined;

  constructor(private readonly _locals: RequestEvent['locals']) {}

  public providers(): Promise<SsoProvider[]> {
    this._providers ??= graceful(
      () => this._locals.api.sso.getProviders(),
      [] as SsoProvider[],
    );

    return this._providers;
  }

  public async provider(): Promise<SsoProvider | undefined> {
    const id = this._locals.globalSettings?.user?.autoRedirectProviderId;
    if (!id) {
      return undefined;
    }

    const providers = await this.providers();

    return providers.find((candidate) => candidate.id === id);
  }

  public async url(): Promise<string> {
    const provider = await this.provider();
    if (!provider) {
      return authRoutes.login;
    }

    return ssoRoutes.login(provider.slug);
  }

  public get gated(): boolean {
    const { user, globalSettings } = this._locals;

    return (
      user === null &&
      Boolean(globalSettings?.access?.requireAuthForCollectionShares)
    );
  }

  public async redirect(origin?: string): Promise<never> {
    if (origin) {
      this._locals.cookies.setCookie(Gateway._cookie, origin, {
        httpOnly: true,
        maxAge: timing.origin,
      });
    }

    redirect(302, await this.url());
  }

  public origin(): string {
    const origin = this._locals.cookies.get(Gateway._cookie);
    if (!origin) {
      return '/';
    }

    this._locals.cookies.deleteCookie(Gateway._cookie);
    return origin;
  }
}
