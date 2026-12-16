import { ApiClient } from '@slink/api';
import {
  type Registry,
  ShareExpirationState,
  SharePasswordState,
} from '@slink/feature/Share';
import { Registry as Catalog } from '@slink/feature/Share/Registry/ShareStateRegistry.svelte';
import { onDestroy } from 'svelte';

import { printErrorsAsToastMessage } from '#lib/utils/ui/printErrorsAsToastMessage.js';
import { routes } from '#lib/utils/url/routes/index.js';

import type { ShareResponse } from '@slink/api/Response';
import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

import type { Feed } from '@slink/lib/state/core/feed/Feed.svelte';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { type Read, resource } from '@slink/lib/state/core/resource.svelte';
import { type Scope, expiry } from '@slink/lib/state/feed/shares.svelte';
import { use } from '@slink/lib/state/use';

export interface ShareStateConfig {
  fetchShare: () => Promise<ShareResponse>;
  key?: () => string;
  onEnsurePublished?: (shareId: string) => Promise<void>;
  onUnpublished?: (shareId: string) => Promise<void> | void;
  initial?: ShareResponse | null;
  registry?: Registry | null;
  expired?: (id: string, value: Date | null) => void;
  protected?: (id: string, value: string | null) => void;
  attributes?: {
    expiration: ShareExpirationState;
    password: SharePasswordState;
  };
}

export class Share {
  private _config: ShareStateConfig;

  private _shareId: string | null = $state(null);
  private _shareUrl: string | null = $state(null);

  private active = true;
  private readonly _request: Read<ShareResponse>;
  private readonly publish = mutation(
    async (signal, id: string, url: string) => {
      signal.throwIfAborted();
      await this._expiration.applyPending(id);
      signal.throwIfAborted();
      await this._config.onEnsurePublished?.(id);
      signal.throwIfAborted();
      return url;
    },
    { key: (id) => id },
  );
  private readonly remove = mutation(
    async (_signal, id: string) => {
      await ApiClient.share.unpublish(id);
    },
    {
      key: (id) => id,
      success: async (_, id) => {
        this._config.registry?.forget(id);
        if (this.active && this._shareId === id) this.clear();
        await this._config.onUnpublished?.(id);
      },
      error: (error) =>
        printErrorsAsToastMessage(
          error instanceof Error ? error : new Error(String(error)),
        ),
    },
  );

  private _expiration: ShareExpirationState;
  private _password: SharePasswordState;

  constructor(config: ShareStateConfig) {
    this._config = config;
    this._request = resource(
      () => config.key?.() ?? 'share',
      () => config.fetchShare(),
    );

    this._expiration = $state.raw(
      config.attributes?.expiration ??
        new ShareExpirationState({
          getShareId: () => this._shareId,
          saved: config.expired,
        }),
    );
    this._password = $state.raw(
      config.attributes?.password ??
        new SharePasswordState({
          getShareId: () => this._shareId,
          saved: config.protected,
        }),
    );

    $effect(() => {
      if (this._request.error) {
        const error = this._request.error;
        printErrorsAsToastMessage(
          error instanceof Error ? error : new Error(String(error)),
        );
      }
    });

    onDestroy(() => {
      this.active = false;
      this._request.stop();
    });
  }

  private _apply(response: ShareResponse): void {
    const expiresAt = response.expiresAt ? new Date(response.expiresAt) : null;
    this._shareId = response.shareId;
    this._shareUrl = routes.share.fromResponse(response);

    if (this._config.attributes) {
      return;
    }

    const registry = this._config.registry;

    if (registry) {
      this._expiration = registry.expiration(response.shareId, { expiresAt });
      this._password = registry.password(response.shareId, {
        requiresPassword: response.requiresPassword,
      });
      return;
    }

    this._expiration.rebindTo(response.shareId, expiresAt);
    this._password.rebindTo(response.shareId, response.requiresPassword);
  }

  get shareUrl(): string | null {
    return this._shareUrl;
  }

  get shareId(): string | null {
    return this._shareId;
  }

  clear = (): void => {
    this._shareId = null;
    this._shareUrl = null;
  };

  get isLoading(): boolean {
    return this._request.pending;
  }

  get isInitialized(): boolean {
    return this._shareId !== null;
  }

  get expiration(): ShareExpirationState {
    return this._expiration;
  }

  get password(): SharePasswordState {
    return this._password;
  }

  load = async () => {
    const key = this._config.key?.();
    const outcome = await this._request.run();
    if (outcome.kind === 'success' && key === this._config.key?.())
      this._apply(outcome.value);
    return outcome;
  };

  hydrate = (response: ShareResponse): void => {
    this._apply(response);
  };

  hasPending(): boolean {
    return this._expiration.hasPending();
  }

  ensurePublished = async (): Promise<string | void> => {
    if (!this.isInitialized) {
      const result = await this.load();
      if (result.kind !== 'success') return;
    }

    const shareId = this._shareId;

    if (shareId === null) {
      return;
    }

    const url = this._shareUrl;
    if (url === null) return;
    const published = await this.publish(shareId, url);
    if (this.active && this._shareId === shareId) return published;
  };

  unpublish = (): Promise<void> => {
    const id = this._shareId;
    if (id === null) return Promise.resolve();
    return this.remove(id);
  };
}

export function createShare(config: ShareStateConfig): Share {
  const share = new Share(config);

  if (config.initial) {
    share.hydrate(config.initial);
  }

  return share;
}

export type Rows = Pick<
  Feed<ShareListItemResponse, Scope>,
  'update' | 'remove'
>;

export function item(
  value: ShareListItemResponse,
  options: {
    feed?: Rows;
    unpublished?: (id: string) => Promise<void> | void;
  },
): Share {
  const response: ShareResponse = {
    shareId: value.shareId,
    shareUrl: value.shareUrl,
    type: value.type,
    created: true,
    expiresAt: value.expiresAt,
    requiresPassword: value.requiresPassword,
  };
  return createShare({
    fetchShare: async () => response,
    initial: response,
    registry: use(Catalog, { optional: true }),
    onUnpublished: async (id) => {
      options.feed?.remove([id]);
      await options.unpublished?.(id);
    },
    expired: (id, value) =>
      options.feed?.update(id, expiry(value?.toISOString() ?? null)),
    protected: (id, value) =>
      options.feed?.update(id, { requiresPassword: value !== null }),
  });
}
