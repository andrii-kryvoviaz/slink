import { ApiClient } from '@slink/api';

import { invalidate } from '$app/navigation';

import type {
  OAuthProviderFormData,
  ProviderUpdate,
} from '@slink/api/Resources/OAuthResource';

import { signal } from '@slink/lib/state';
import { adapt, mutation } from '@slink/lib/state/core/mutation.svelte';

export class Providers {
  private readonly signal = signal();
  private version = 0;
  readonly create = adapt(
    mutation(
      ({ data }: { data: OAuthProviderFormData }) =>
        ApiClient.oauth.create(data),
      { key: ({ data }) => data.slug, success: () => this.refresh() },
    ),
    (data: OAuthProviderFormData) => ({ data }),
  );
  readonly update = adapt(
    mutation(
      ({ id, data }: { id: string; data: ProviderUpdate }) =>
        ApiClient.oauth.update(id, data),
      { key: ({ id }) => id, success: () => this.refresh() },
    ),
    (id: string, data: ProviderUpdate) => ({ id, data }),
  );
  readonly remove = adapt(
    mutation(({ id }: { id: string }) => ApiClient.oauth.remove(id), {
      key: ({ id }) => id,
      success: () => this.refresh(),
    }),
    (id: string) => ({ id }),
  );
  readonly move = adapt(
    mutation(
      ({ id, position }: { id: string; position: number }) =>
        ApiClient.oauth.move(id, position),
      { key: ({ id }) => id, success: () => this.refresh({ settings: false }) },
    ),
    (id: string, position: number) => ({ id, position }),
  );

  get revision() {
    return this.version;
  }
  pending(id: string) {
    return (
      this.create.has(id) ||
      this.update.has(id) ||
      this.remove.has(id) ||
      this.move.has(id)
    );
  }
  enable(id: string, enabled: boolean) {
    return this.update(id, { enabled });
  }

  private async refresh(options: { settings?: boolean } = {}) {
    this.signal.throwIfAborted();
    this.version += 1;
    if (options.settings !== false) await invalidate('app:settings');
    this.signal.throwIfAborted();
    await invalidate('app:sso-providers');
  }
}
