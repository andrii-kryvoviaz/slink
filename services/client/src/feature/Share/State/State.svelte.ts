import { onDestroy } from 'svelte';

import { printErrorsAsToastMessage } from '#lib/utils/ui/printErrorsAsToastMessage.js';
import { routes } from '#lib/utils/url/routes/index.js';

import type { ShareResponse } from '@slink/api/Response';
import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

import { use } from '@slink/lib/state';
import { type Read, resource } from '@slink/lib/state/core/resource.svelte';
import { Query } from '@slink/lib/state/entity/query';
import {
  type Expiration,
  type Password,
  Shares,
} from '@slink/lib/state/shares.svelte';

export interface ShareStateConfig {
  fetchShare: () => Promise<ShareResponse>;
  key?: () => string;
  initial?: ShareResponse | null;
  fields?: {
    expiration: Expiration;
    password: Password;
  };
}

type Link = { id: string; url: string };

function toast(error: unknown) {
  printErrorsAsToastMessage(
    error instanceof Error ? error : new Error(String(error)),
  );
}

export class Share {
  private readonly shares = use(Shares);
  private readonly query = new Query(this.shares.store);
  private readonly config: ShareStateConfig;
  private readonly request: Read<ShareResponse>;
  private link = $state.raw<Link | null>(null);

  readonly expiration: Expiration;
  readonly password: Password;

  constructor(config: ShareStateConfig) {
    this.config = config;
    this.request = resource(
      () => config.key?.() ?? 'share',
      () => this.fetch(),
    );
    this.expiration =
      config.fields?.expiration ?? this.shares.expiration(() => this.shareId);
    this.password =
      config.fields?.password ?? this.shares.password(() => this.shareId);

    $effect(() => {
      const error = this.request.error;
      if (error) toast(error);
    });

    onDestroy(() => {
      this.request.stop();
    });
  }

  private async fetch(): Promise<ShareResponse> {
    const { value } = await this.query.run(async () => {
      const value = await this.config.fetchShare();
      return { data: [{ ...value, id: value.shareId }], value };
    });
    return value;
  }

  private apply(response: ShareResponse): void {
    this.link = {
      id: response.shareId,
      url: routes.share.fromResponse(response),
    };
  }

  get shareUrl(): string | null {
    return this.link?.url ?? null;
  }

  get shareId(): string | null {
    return this.link?.id ?? null;
  }

  get isLoading(): boolean {
    return this.request.pending;
  }

  get unpublishing(): boolean {
    const id = this.shareId;
    return id !== null && this.shares.store.commands.pending(id);
  }

  get isInitialized(): boolean {
    const id = this.shareId;
    return id !== null && this.shares.store.has(id);
  }

  load = async () => {
    const key = this.config.key?.();
    const outcome = await this.request.run();
    if (outcome.kind === 'success' && key === this.config.key?.())
      this.apply(outcome.value);
    return outcome;
  };

  hydrate = (response: ShareResponse): void => {
    const { shareId, expiresAt, requiresPassword } = response;
    this.query.merge(shareId, { expiresAt, requiresPassword });
    this.apply(response);
  };

  ensurePublished = async (): Promise<string | void> => {
    if (!this.isInitialized) {
      const result = await this.load();
      if (result.kind !== 'success') return;
    }
    return this.shareUrl ?? undefined;
  };

  unpublish = async (): Promise<void> => {
    const id = this.shareId;
    if (id === null) return;
    try {
      await this.shares.unpublish(id);
    } catch (error) {
      if (this.shares.active) toast(error);
      throw error;
    }
  };
}

export function createShare(config: ShareStateConfig): Share {
  const share = new Share(config);

  if (config.initial) {
    share.hydrate(config.initial);
  }

  return share;
}

export function item(value: ShareListItemResponse): Share {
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
  });
}
