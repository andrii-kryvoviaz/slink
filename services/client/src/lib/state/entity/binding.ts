import type { Shared } from '@slink/lib/state/core/feed/Feed.svelte';

import type { DeepPartial } from '@slink/utils/object/deepMerge';

import { Query } from './query';
import type { Store } from './store.svelte';

type Reading<E> =
  { kind: 'full'; value: E } | { kind: 'partial'; value: DeepPartial<E> };

export type Projection<T, E> = {
  read: (row: T) => Reading<E> | undefined;
  write: (value: E, row: T) => T;
  keep?: (value: DeepPartial<E>) => boolean;
};

export function binding<T extends object, E extends object>(
  store: Store<E>,
  projection: Projection<T, E>,
): Shared<T> {
  const query = new Query(store);
  return {
    mark: (initial) => query.read(initial),
    get initial() {
      return store.initial;
    },
    view: (id, row) => {
      if (!store.has(id)) return;
      const source = projection.read(row);
      if (source?.kind === 'full') {
        const value = store.view(id, source.value);
        if (!value || (projection.keep && !projection.keep(value))) return;
        return projection.write(value, row);
      }
      if (!projection.keep || projection.keep(store.edit(id) ?? {})) return row;
    },
    accept: (id, row, since) => {
      const source = projection.read(row);
      if (source?.kind === 'full') store.accept(id, source.value, since);
      else if (source) store.merge(id, source.value, since);
    },
    retain: (ids) => query.retain(ids),
  };
}
