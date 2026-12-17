import { ApiClient } from '@slink/api';

import { invalidate } from '$app/navigation';

import type {
  OAuthProviderDetails,
  OAuthProviderFormData,
  ProviderUpdate,
} from '@slink/api/Resources/OAuthResource';

import { signal } from '@slink/lib/state';
import { report } from '@slink/lib/state/core/operation';
import { resource } from '@slink/lib/state/core/resource.svelte';
import { Query } from '@slink/lib/state/entity/query';
import { Scoped } from '@slink/lib/state/entity/scoped';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import type { DeepPartial } from '@slink/utils/object/deepMerge';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

type Provider = OAuthProviderDetails;

export class Providers extends Scoped<Provider> {
  private readonly signal = signal();
  private order: () => readonly Provider[] = () => [];
  private readonly details = this.commands.command(
    async ({ id, data }: { id: string; data: ProviderUpdate }) => {
      await ApiClient.oauth.update(id, data);
      return { value: undefined, changes: [] };
    },
  );
  private readonly removal = this.commands.command(
    async ({ id }: { id: string }) => {
      await ApiClient.oauth.remove(id);
      return { value: undefined, changes: [{ kind: 'remove' as const, id }] };
    },
  );

  list(initial: () => Provider[]) {
    const query = new Query(this);
    const seed = initial();
    const read = query.read(true);
    query.retain(seed.map(({ id }) => id));
    for (const row of seed) this.accept(row.id, row, read.at);
    read.close();
    const source = resource(
      initial,
      (_signal, data) => query.run(async () => ({ data })),
      { data: seed },
    );
    const rows = () =>
      this.apply(source.value?.data ?? []).toSorted(
        (left, right) => left.sortOrder - right.sortOrder,
      );
    this.order = rows;
    return {
      get rows() {
        return rows();
      },
    };
  }

  item(id: string) {
    const pending = () => this.pending(id);
    return {
      get pending() {
        return pending();
      },
      enable: (value: boolean) =>
        this.attempt(id, () => this.enable(id, value)),
      remove: () => this.attempt(id, () => this.erase(id)),
      move: (position: number) =>
        this.attempt(id, () => this.move(id, position)),
    };
  }

  async create(data: OAuthProviderFormData) {
    this.signal.throwIfAborted();
    await ApiClient.oauth.create(data);
    await this.refresh();
  }

  update(id: string, data: ProviderUpdate) {
    return this.write(() => this.details({ id, data }));
  }

  private enable(id: string, enabled: boolean) {
    return this.stage([{ id, enabled }], () =>
      ApiClient.oauth.update(id, { enabled }),
    );
  }

  private async erase(id: string) {
    await this.write(() => this.removal({ id }));
    toast.success(messages.provider.deleted);
  }

  private move(id: string, position: number) {
    const rows = this.order();
    const ids = rows.map((row) => row.id);
    const from = ids.indexOf(id);
    if (from === -1 || from === position) return Promise.resolve();
    ids.splice(from, 1);
    ids.splice(position, 0, id);
    const shifted = rows.flatMap((row) => {
      const sortOrder = ids.indexOf(row.id);
      if (row.sortOrder === sortOrder) return [];
      return [{ id: row.id, sortOrder }];
    });
    return this.stage(shifted, () => ApiClient.oauth.move(id, position), {
      settings: false,
    });
  }

  private async write(send: () => Promise<void>) {
    this.signal.throwIfAborted();
    await send();
    await this.refresh();
  }

  private async stage(
    patches: readonly ({ id: string } & DeepPartial<Provider>)[],
    send: () => Promise<void>,
    options: { settings?: boolean } = {},
  ) {
    this.signal.throwIfAborted();
    const changes = patches.flatMap(({ id, ...value }) => {
      const change = this.begin(id, value);
      if (!change) return [];
      return [change];
    });
    const revert = () => {
      for (const change of changes) change.revert();
    };
    if (changes.length !== patches.length) return revert();
    try {
      await this.commands.run(
        patches.map(({ id }) => id),
        async () => {
          await send();
          return { value: undefined, changes: [] };
        },
      );
    } catch (cause) {
      revert();
      throw cause;
    }
    for (const change of changes) change.commit();
    await this.refresh(options);
  }

  private async attempt(id: string, run: () => Promise<void>) {
    if (this.pending(id)) return false;
    try {
      await run();
      return true;
    } catch (cause) {
      report(cause);
      return false;
    }
  }

  private async refresh(options: { settings?: boolean } = {}) {
    this.signal.throwIfAborted();
    if (options.settings !== false) await invalidate('app:settings');
    this.signal.throwIfAborted();
    await invalidate('app:sso-providers');
  }
}
