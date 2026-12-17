import { ApiClient } from '@slink/api';
import type { ApiKeyFormData } from '@slink/feature/User/ApiKey/types';

import { ValidationException } from '@slink/api/Exceptions';
import type {
  CreateApiKeyRequest,
  CreateApiKeyResponse,
} from '@slink/api/Resources/ApiKeyResource';

import { close, context, use } from '@slink/lib/state';
import { command, mutation } from '@slink/lib/state/core/mutation.svelte';
import { resource } from '@slink/lib/state/core/resource.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

export class Keys {
  private readonly listing = resource(
    () => undefined,
    () => ApiClient.apiKey.getApiKeys(),
  );
  readonly create = mutation(
    (data: CreateApiKeyRequest) => ApiClient.apiKey.createApiKey(data),
    {
      key: (data) => data,
      success: async () => {
        await this.listing.refresh();
      },
    },
  );
  private readonly revocation = mutation(
    ({ id }: { id: string }) => ApiClient.apiKey.revokeApiKey(id),
    {
      key: ({ id }) => id,
      success: async () => {
        await this.listing.refresh();
        if (this.revocation.active) toast.success(messages.apiKey.revoked);
      },
      error: () => {
        toast.error(messages.apiKey.failedToRevoke);
      },
    },
  );

  readonly revoke;

  constructor() {
    const revocation = this.revocation;
    this.revoke = command(
      async (id: string) => {
        if (revocation.has(id)) return false;
        return revocation({ id }).then(
          () => true,
          () => false,
        );
      },
      {
        get pending() {
          return revocation.pending;
        },
      },
    );
  }

  get items() {
    return this.listing.value ?? [];
  }
  get loading() {
    return this.listing.pending;
  }
}

export const Input = context<{
  readonly open: boolean;
  dismiss: () => void;
}>();

export class Creation {
  private readonly keys = use(Keys);
  private readonly input = use(Input);
  private secret = $state.raw<CreateApiKeyResponse | null>(null);
  errors = $state<Record<string, string>>({});
  draft = $state<ApiKeyFormData>({ name: '', expiresAt: null });

  get created() {
    return this.input.open ? this.secret : null;
  }

  readonly create = mutation(
    (data: CreateApiKeyRequest) => this.keys.create(data),
    {
      success: (created) => {
        if (!this.input.open) return;
        this.secret = created;
        toast.success(messages.apiKey.created);
      },
      error: (error) => {
        if (!this.input.open) return;
        if (error instanceof ValidationException) this.errors = error.fields;
        else toast.error(messages.apiKey.failedToCreate);
      },
    },
  );
  readonly download = mutation(
    ({ key }: { key: string }) =>
      ApiClient.apiKey.getShareXConfig(window.location.origin, key),
    {
      success: (config) => {
        if (!this.input.open) return;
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
        this.dismiss();
      },
      error: () => {
        if (this.input.open)
          toast.error(messages.apiKey.failedToGenerateConfig);
      },
    },
  );

  constructor() {
    close(() => {
      this.secret = null;
    });
  }

  readonly submit = async (form: ApiKeyFormData) => {
    if (!this.input.open || this.create.pending) return;
    this.errors = {};
    const data: CreateApiKeyRequest = { name: form.name.trim() };
    if (form.expiresAt) data.expiresAt = form.expiresAt.toISOString();
    await this.create(data).catch(() => {});
  };
  readonly save = async () => {
    const created = this.created;
    if (!created || this.download.pending) return;
    await this.download({ key: created.key }).catch(() => {});
  };
  readonly dismiss = () => {
    this.secret = null;
    this.input.dismiss();
  };
}
