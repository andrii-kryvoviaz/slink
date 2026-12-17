import { ApiClient } from '@slink/api';

import type { UserListingItem, UserListingResponse } from '@slink/api/Response';

import { UserRole, UserStatus } from '@slink/lib/auth/Type/User';
import { resource } from '@slink/lib/state/core/resource.svelte';
import { action } from '@slink/lib/state/entity/action';
import { Query } from '@slink/lib/state/entity/query';
import { Scoped } from '@slink/lib/state/entity/scoped';

const timing = { minimum: 300 } as const;

export class Users extends Scoped<UserListingItem> {
  item(id: () => string) {
    const bind = action(id);
    const pending = () => this.pending(id());
    return {
      get pending() {
        return pending();
      },
      activate: bind(this.status, () => ({ status: UserStatus.Active })),
      suspend: bind(this.status, () => ({ status: UserStatus.Suspended })),
      grant: bind(this.role, (role: UserRole) => ({ role, enabled: true })),
      revoke: bind(this.role, (role: UserRole) => ({ role, enabled: false })),
      remove: bind(this.erase, (purge: boolean) => ({ purge })),
    };
  }

  query<Key>(
    key: () => Key,
    fetch: (signal: AbortSignal, key: Key) => Promise<UserListingResponse>,
  ) {
    const query = new Query(this);
    const result = resource(key, (signal, key) =>
      query.run(async () => {
        const value = await fetch(signal, key);
        signal.throwIfAborted();
        return value;
      }),
    );
    const rows = () => this.apply(result.value?.data ?? []);
    return {
      get items() {
        return rows();
      },
      get loading() {
        return result.value === undefined && !result.failed;
      },
      get refreshing() {
        return result.refreshing;
      },
      get error() {
        return result.error;
      },
      get empty() {
        return result.ready && rows().length === 0;
      },
      get meta() {
        return result.value?.meta;
      },
      refresh: () => result.run(),
    };
  }

  readonly status = this.commands.command(
    async ({ id, status }: { id: string; status: UserStatus }) => ({
      value: undefined,
      changes: [
        {
          kind: 'patch' as const,
          id,
          value: await ApiClient.user.changeUserStatus(id, status),
        },
      ],
    }),
    { min: timing.minimum },
  );
  readonly role = this.commands.command(
    async ({
      id,
      role,
      enabled,
    }: {
      id: string;
      role: UserRole;
      enabled: boolean;
    }) => {
      let value;
      if (enabled) value = await ApiClient.user.grantRole(id, role);
      else value = await ApiClient.user.revokeRole(id, role);
      return {
        value: undefined,
        changes: [{ kind: 'patch' as const, id, value }],
      };
    },
    { min: timing.minimum },
  );
  readonly erase = this.commands.command(
    async ({ id, purge }: { id: string; purge: boolean }) => {
      if (purge) await ApiClient.user.purgeUser(id);
      else await ApiClient.user.changeUserStatus(id, UserStatus.Deleted);
      return { value: undefined, changes: [{ kind: 'remove' as const, id }] };
    },
    { min: timing.minimum },
  );
}
