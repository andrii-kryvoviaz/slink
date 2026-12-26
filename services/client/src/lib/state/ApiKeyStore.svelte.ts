import { ApiClient } from '@slink/api';
import type { ApiKeyFormData } from '@slink/feature/User/ApiKey/types';

import { ValidationException } from '@slink/api/Exceptions';
import type {
  ApiKeyResponse,
  CreateApiKeyRequest,
  CreateApiKeyResponse,
} from '@slink/api/Resources/ApiKeyResource';
import type { Moment } from '@slink/api/Response/Common/Fields';

import { close, use } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { failure, ignore, key, success } from '@slink/lib/state/core/operation';
import { resource } from '@slink/lib/state/core/resource.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { stamp } from '@slink/utils/date.svelte';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

type Change = (keys: ApiKeyResponse[]) => ApiKeyResponse[];

export class Keys {
  private readonly listing = resource(
    () => undefined,
    () => ApiClient.apiKey.getApiKeys(),
  );
  readonly create = mutation((data: CreateApiKeyRequest) =>
    ApiClient.apiKey.createApiKey(data),
  ).pipe(
    key((data) => data),
    success((created, data) => {
      let expiresAt: Moment | null = null;
      if (data.expiresAt) expiresAt = stamp(new Date(data.expiresAt));
      return this.apply((keys) => [
        {
          id: created.keyId,
          name: created.name,
          createdAt: stamp(new Date()),
          expiresAt,
          lastUsedAt: null,
          isExpired: false,
        },
        ...keys.filter((item) => item.id !== created.keyId),
      ]);
    }),
  );
  readonly revoke = mutation((id: string) =>
    ApiClient.apiKey.revokeApiKey(id),
  ).pipe(
    key((id) => id),
    ignore(),
    success((_value, id) =>
      this.apply((keys) => keys.filter((item) => item.id !== id)),
    ),
    success(() => toast.success(messages.apiKey.revoked)),
    failure(() => toast.error(messages.apiKey.failedToRevoke)),
  );

  get items() {
    return this.listing.value ?? [];
  }
  get loading() {
    return this.listing.pending;
  }

  private async apply(change: Change) {
    this.listing.set(change(this.items));
    await this.listing.refresh();
  }
}

export interface Input {
  readonly open: boolean;
  dismiss: () => void;
}

export class Creation {
  private readonly keys = use(Keys);
  private secret = $state.raw<CreateApiKeyResponse | null>(null);
  errors = $state<Record<string, string>>({});
  draft = $state<ApiKeyFormData>({ name: '', expiresAt: null });

  get created() {
    return this.input.open ? this.secret : null;
  }

  readonly create = mutation((data: CreateApiKeyRequest) =>
    this.keys.create(data),
  ).pipe(
    success((created) => {
      if (!this.input.open) return;
      this.secret = created;
      toast.success(messages.apiKey.created);
    }),
    failure((error) => {
      if (!this.input.open) return;
      if (error instanceof ValidationException) this.errors = error.fields;
      else toast.error(messages.apiKey.failedToCreate);
    }),
  );
  readonly download = mutation(({ key }: { key: string }) =>
    ApiClient.apiKey.getShareXConfig(window.location.origin, key),
  ).pipe(
    success((config) => {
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
    }),
    failure(() => {
      if (this.input.open) toast.error(messages.apiKey.failedToGenerateConfig);
    }),
  );

  constructor(private readonly input: Input) {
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
