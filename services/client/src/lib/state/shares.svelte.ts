import { ApiClient } from '@slink/api';

import type { Target } from '@slink/api/Resources/ShareResource';
import type { ShareResponse } from '@slink/api/Response';
import type { Moment } from '@slink/api/Response/Common/Fields';
import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

import { signal } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { key } from '@slink/lib/state/core/operation';
import type { Projection } from '@slink/lib/state/entity/binding';
import { type Field, field } from '@slink/lib/state/entity/field.svelte';
import { Scoped } from '@slink/lib/state/entity/scoped';

import { instant, stamp } from '@slink/utils/date.svelte';
import type { PreviewParams } from '@slink/utils/url';
import { routes } from '@slink/utils/url/routes';

type Protection = {
  expiration?: Date | null;
  password?: string | null;
};
type Publish = ({ imageId: string } | { share: ShareResponse }) & Protection;

export type Applied = { expires: boolean; password: boolean };
type Publication = {
  shareId: string;
  expires: Date | null;
  password: string | null;
};

export type Fact = Pick<ShareResponse, 'expiresAt' | 'requiresPassword'>;
export type Expiration = Field<Date | null, Date | null>;
export type Password = Field<boolean, string | null>;

function fact(value: Fact): Fact {
  return {
    expiresAt: value.expiresAt,
    requiresPassword: value.requiresPassword,
  };
}

function expired(value: Moment | null) {
  return value !== null && value.timestamp * 1000 < Date.now();
}

export const adapter: Projection<ShareListItemResponse, Fact> = {
  read: (row) => ({ kind: 'full', value: row }),
  write: (value, row) => {
    const { expiresAt, requiresPassword } = value;
    if (expiresAt?.timestamp !== row.expiresAt?.timestamp)
      return {
        ...row,
        expiresAt,
        requiresPassword,
        isExpired: expired(expiresAt),
      };
    if (requiresPassword !== row.requiresPassword)
      return { ...row, requiresPassword };
    return row;
  },
};

export class Shares {
  readonly store = new Scoped(fact);
  private readonly signal = signal();
  private readonly write = mutation(
    async (
      { action }: { id: string; action: () => Promise<void> },
      { signal },
    ) => {
      signal.throwIfAborted();
      await action();
      signal.throwIfAborted();
    },
  ).pipe(key(({ id }) => id));

  readonly expiration = field(this.store, {
    read: ({ expiresAt }) => {
      if (!expiresAt) return null;
      return instant(expiresAt);
    },
    write: (date: Date | null) => ({ expiresAt: date && stamp(date) }),
    send: (id, date) =>
      this.write({ id, action: () => ApiClient.share.setExpiration(id, date) }),
  });

  readonly password = field(this.store, {
    read: (value) => value.requiresPassword ?? false,
    write: (secret: string | null) => ({ requiresPassword: secret !== null }),
    send: (id, secret) =>
      this.write({ id, action: () => ApiClient.share.setPassword(id, secret) }),
  });

  get active() {
    return !this.signal.aborted;
  }

  readonly issue = async (
    target: Target,
    params?: PreviewParams,
  ): Promise<ShareResponse> => {
    this.signal.throwIfAborted();
    const value = await ApiClient.share.create(target, params);
    this.signal.throwIfAborted();
    return value;
  };

  readonly publish = async (input: Publish): Promise<string> => {
    const protection = {
      expiration: input.expiration,
      password: input.password,
    };
    let value;
    if ('imageId' in input)
      value = await this.issue({ type: 'media', id: input.imageId });
    else value = input.share;
    await this.complete(value.shareId, protection);
    return routes.share.fromResponse(value);
  };

  readonly unpublish = (id: string): Promise<void> =>
    this.store.commands.run([id], async () => {
      await this.write({ id, action: () => ApiClient.share.unpublish(id) });
      return { value: undefined, changes: [{ kind: 'remove', id }] };
    });

  readonly customize = (input: Publication, applied: Applied): Promise<void> =>
    this.complete(
      input.shareId,
      { expiration: input.expires, password: input.password },
      applied,
    );

  private complete(
    id: string,
    protection: Protection,
    applied?: Applied,
  ): Promise<void> {
    const { expiration, password } = protection;
    return this.write({
      id,
      action: async () => {
        if (
          expiration !== undefined &&
          (expiration !== null || applied === undefined || applied.expires)
        ) {
          await ApiClient.share.setExpiration(id, expiration);
          this.signal.throwIfAborted();
          if (applied) applied.expires = expiration !== null;
        }
        this.signal.throwIfAborted();
        if (
          password !== undefined &&
          (password !== null || applied === undefined || applied.password)
        ) {
          await ApiClient.share.setPassword(id, password);
          this.signal.throwIfAborted();
          if (applied) applied.password = password !== null;
        }
        this.signal.throwIfAborted();
        await ApiClient.share.publish(id);
      },
    });
  }
}
