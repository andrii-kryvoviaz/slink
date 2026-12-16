import { themeIcons } from '@slink/theme.icons';
import { error, redirect } from '@sveltejs/kit';

import { browser } from '$app/env';
import { goto } from '$app/navigation';

import { type ApiClientType, createApiClient } from '@slink/api/Client';

import '@slink/lib/utils/i18n/messages/api.language';

import '@slink/utils/string/stringExtensions';
import { preloadIconSet } from '@slink/utils/ui/preloadIconSet';

export class Application {
  private static _api: ApiClientType | undefined;
  private static _bootstrapped: Promise<void> | null = null;
  private static _redirectingUnauthorized: Promise<void> | null = null;

  static get api(): ApiClientType {
    if (!browser) {
      throw new Error('Use the request API client on the server.');
    }

    this._api ??= createApiClient(globalThis.fetch);
    return this._api;
  }

  static async initialize(
    fetch: typeof globalThis.fetch,
    gatewayUrl: string,
  ): Promise<ApiClientType> {
    const api = createApiClient(fetch);
    this.registerApiEventHandlers(api, gatewayUrl);

    if (browser) {
      this._api = api;
    }

    this._bootstrapped ??= this.bootstrap();
    await this._bootstrapped;
    return api;
  }

  private static async bootstrap(): Promise<void> {
    await preloadIconSet(themeIcons);
  }

  private static registerApiEventHandlers(
    api: ApiClientType,
    gatewayUrl: string,
  ): void {
    api.on('unauthorized', () => this.redirectToLogin(gatewayUrl));

    api.on('forbidden', () => {
      error(403, 'You do not have permission to access this page.');
    });
  }

  private static redirectToLogin(gatewayUrl: string): Promise<void> {
    if (!browser) {
      redirect(302, gatewayUrl);
    }

    this._redirectingUnauthorized ??= goto(gatewayUrl, {
      refreshAll: true,
    }).finally(() => {
      this._redirectingUnauthorized = null;
    });

    return this._redirectingUnauthorized;
  }
}
