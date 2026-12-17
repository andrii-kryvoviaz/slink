import { ApiClient } from '@slink/api';

import type { UserListingItem, UserListingResponse } from '@slink/api/Response';

import { UserRole, UserStatus } from '@slink/lib/auth/Type/User';
import { resource } from '@slink/lib/state/core/resource.svelte';
import { action } from '@slink/lib/state/entity/action';
import { Query } from '@slink/lib/state/entity/query';
import { Scoped } from '@slink/lib/state/entity/scoped';

import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';

const timing = { minimum: 300 } as const;

export class Users extends Scoped<UserListingItem> {
  item(id: () => string) {
    const run = action(id);
    const pending = () => this.pending(id());
    const feedback = (cause: unknown) =>
      printErrorsAsToastMessage(cause instanceof Error ? cause : undefined);
    return {
      get pending() {
        return pending();
      },
      activate: () => run((id) => this.status(id, UserStatus.Active), feedback),
      suspend: () =>
        run((id) => this.status(id, UserStatus.Suspended), feedback),
      grant: (role: UserRole) =>
        run((id) => this.role(id, role, true), feedback),
      revoke: (role: UserRole) =>
        run((id) => this.role(id, role, false), feedback),
      remove: (purge: boolean) => run((id) => this.erase(id, purge), feedback),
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

  status(id: string, status: UserStatus) {
    return this.commands.run(
      [id],
      async () => ({
        value: undefined,
        changes: [
          {
            kind: 'patch',
            id,
            value: await ApiClient.user.changeUserStatus(id, status),
          },
        ],
      }),
      timing.minimum,
    );
  }
  role(id: string, role: UserRole, enabled: boolean) {
    return this.commands.run(
      [id],
      async () => {
        let value;
        if (enabled) value = await ApiClient.user.grantRole(id, role);
        else value = await ApiClient.user.revokeRole(id, role);
        return { value: undefined, changes: [{ kind: 'patch', id, value }] };
      },
      timing.minimum,
    );
  }
  erase(id: string, purge: boolean) {
    return this.commands.run(
      [id],
      async () => {
        if (purge) await ApiClient.user.purgeUser(id);
        else await ApiClient.user.changeUserStatus(id, UserStatus.Deleted);
        return { value: undefined, changes: [{ kind: 'remove', id }] };
      },
      timing.minimum,
    );
  }
}
