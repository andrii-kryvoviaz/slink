import { ApiClient } from '@slink/api';

import { ValidationException } from '@slink/api/Exceptions';
import type {
  ApiKeyResponse,
  CreateApiKeyRequest,
  CreateApiKeyResponse,
} from '@slink/api/Resources/ApiKeyResource';

import { signal } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { resource } from '@slink/lib/state/core/resource.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

export class Keys {
  private readonly owner = signal();
  private readonly listing = resource(
    () => undefined,
    () => ApiClient.apiKey.getApiKeys(),
  );
  private _createdKey = $state<CreateApiKeyResponse | null>(null);
  private _downloadCompleted = $state(false);
  readonly create = mutation(
    (_signal: AbortSignal, data: CreateApiKeyRequest) =>
      ApiClient.apiKey.createApiKey(data),
    {
      success: async (created) => {
        this._createdKey = created;
        this._downloadCompleted = false;
        await this.listing.refresh();
        if (!this.owner.aborted) toast.success(messages.apiKey.created);
      },
      error: (error) => {
        if (!(error instanceof ValidationException))
          toast.error(messages.apiKey.failedToCreate);
      },
    },
  );
  readonly revoke = mutation(
    (_signal: AbortSignal, id: string) => ApiClient.apiKey.revokeApiKey(id),
    {
      key: (id: string) => id,
      success: async () => {
        await this.listing.refresh();
        if (!this.owner.aborted) toast.success(messages.apiKey.revoked);
      },
      error: () => {
        toast.error(messages.apiKey.failedToRevoke);
      },
    },
  );
  get apiKeys(): ApiKeyResponse[] {
    return this.listing.value ?? [];
  }
  get createdKey() {
    return this._createdKey;
  }
  get isEmpty() {
    return this.apiKeys.length === 0;
  }
  get isCreating() {
    return this.create.pending;
  }
  get isRevoking() {
    return this.revoke.pending;
  }
  get isLoading() {
    return this.listing.pending;
  }
  get hasError() {
    return this.listing.failed;
  }
  get error() {
    return this.listing.error;
  }
  get isDownloadingConfig() {
    return this.configuration.pending;
  }
  get downloadCompleted() {
    return this._downloadCompleted;
  }
  async load() {
    if (!this.listing.pending && !this.listing.ready) await this.listing.run();
  }
  async refresh() {
    await this.listing.refresh();
  }
  findById(id: string) {
    return this.apiKeys.find((key) => key.id === id);
  }
  clearCreatedKey() {
    this._createdKey = null;
  }
  private readonly configuration = mutation(
    (_signal: AbortSignal, base: string, key?: string) =>
      ApiClient.apiKey.getShareXConfig(base, key),
    {
      success: (config) => {
        const blob = new Blob([JSON.stringify(config, null, 2)], {
          type: 'application/json',
        });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'slink-sharex-config.sxcu';
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
        this._downloadCompleted = true;
      },
      error: () => {
        toast.error(messages.apiKey.failedToGenerateConfig);
      },
    },
  );
  async downloadShareXConfig(base: string, key?: string) {
    this._downloadCompleted = false;
    await this.configuration(base, key);
  }
}
