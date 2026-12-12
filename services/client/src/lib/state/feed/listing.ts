import { ApiClient } from '@slink/api';

import { page } from '$app/state';

import type { ApiClientType } from '@slink/api/Client';

import type {
  TableKey,
  UserSettings,
} from '@slink/lib/settings/UserSettings.svelte';
import {
  type Extension,
  Feed,
  type Listing,
  type Shared,
} from '@slink/lib/state/core/feed/Feed.svelte';
import {
  type Paging,
  type Query,
  limits,
} from '@slink/lib/state/core/feed/paging';
import { Selection } from '@slink/lib/state/core/selection.svelte';
import { type Codec, UrlState } from '@slink/lib/state/core/url.svelte';
import type { Store } from '@slink/lib/state/entity/store.svelte';

import { type DeepPartial, deepMerge } from '@slink/utils/object/deepMerge';

type Entity<T, E> = (changes: DeepPartial<E>) => DeepPartial<T> | undefined;

export type Plugin<T extends object, F, E extends object> = (
  feed: Feed<T, F>,
  store: Store<E>,
) => () => void;

export type Binding<T extends object, F, E extends object> =
  | {
      store: () => Store<NoInfer<T>>;
      entity?: undefined;
      extensions?: Plugin<T, F, NoInfer<T>>[];
    }
  | {
      store: () => Store<E>;
      entity: Entity<T, E>;
      extensions?: Plugin<T, F, E>[];
    };

type Sizing =
  | { table: TableKey; size?: undefined }
  | { table?: undefined; size?: (settings: UserSettings) => number };

export type Spec<T extends object, F, E extends object> = Sizing & {
  key: (item: T) => string;
  paging: Paging;
  url?: Codec<F>;
  shared?: Binding<T, F, E>;
  load: (
    query: Query,
    filter: F,
    api: ApiClientType,
    signal?: AbortSignal,
  ) => Promise<Listing<T>>;
};

export type Filter<F> = { readonly current: F };

export type Data<T> = { listing: Listing<T> | null };

type Value<R> = [R] extends [never]
  ? undefined
  : R extends Filter<infer F>
    ? F
    : never;

export type Opened<T extends object, R = never> = {
  feed: Feed<T, Value<R>>;
  selection: Selection<T>;
} & ([R] extends [never] ? unknown : { filter: R });

type Base<T extends object, F> = {
  limit(settings: UserSettings): number;
  read(
    api: ApiClientType,
    settings: UserSettings,
    filter: F,
  ): Promise<Listing<T>>;
};

export type Filtered<T extends object, F> = Base<T, F> & {
  open(data: Data<T>, inputs: { filter: () => F }): Opened<T, Filter<F>>;
};

export type Routed<T extends object, F> = Base<T, F> & {
  open(data: Data<T>): Opened<T, UrlState<F>>;
};

export type Plain<T extends object> = Base<T, undefined> & {
  open(data: Data<T>): Opened<T>;
};

function shared<T extends object, E extends object>(
  store: Store<E>,
  entity: Entity<T, E>,
): Shared<T> {
  return {
    get now() {
      return store.now;
    },
    view: (id, row) => {
      if (!store.has(id)) return;
      const changes = store.edit(id);
      if (!changes) return row;
      const mapped = entity(changes);
      if (mapped === undefined) return;
      return deepMerge(row, mapped);
    },
    settle: (ids, since) => store.settle(ids, since),
  };
}

function plug<T extends object, F, E extends object>(
  store: Store<E>,
  extensions: Plugin<T, F, E>[] = [],
): Extension<T, F>[] {
  return extensions.map((extension) => (feed) => extension(feed, store));
}

function bind<T extends object, F, E extends object>(
  binding: Binding<T, F, E> | undefined,
): { stores: Shared<T>[]; extensions: Extension<T, F>[] } {
  if (!binding) return { stores: [], extensions: [] };
  if (binding.entity === undefined) {
    const store = binding.store();
    return { stores: [store], extensions: plug(store, binding.extensions) };
  }
  const store = binding.store();
  return {
    stores: [shared(store, binding.entity)],
    extensions: plug(store, binding.extensions),
  };
}

export function listing<T extends object, F, E extends object = T>(
  spec: Spec<T, F, E> & { url: Codec<F> },
): Routed<T, F>;
export function listing<T extends object, E extends object = T>(
  spec: Spec<T, undefined, E> & { url?: undefined },
): Plain<T>;
export function listing<T extends object, F, E extends object = T>(
  spec: Spec<T, F, E> & { url?: undefined },
): Filtered<T, F>;
export function listing<T extends object, F, E extends object>(
  spec: Spec<T, F | undefined, E>,
): unknown {
  function limit(settings: UserSettings) {
    if (spec.table) return settings.table[spec.table].pageSize;
    if (spec.size) return spec.size(settings);
    return limits.page;
  }

  function read(
    api: ApiClientType,
    settings: UserSettings,
    filter: F | undefined,
  ) {
    const query = spec.paging.query(1, undefined, limit(settings));
    return spec.load(query, filter, api);
  }

  function build(data: Data<T>, filter: () => F | undefined) {
    const { settings } = page.data;
    const { table } = spec;
    const { stores, extensions } = bind(spec.shared);
    const feed = new Feed<T, F | undefined>(
      {
        key: spec.key,
        paging: spec.paging,
        load: (query, value, signal) =>
          spec.load(query, value, ApiClient, signal),
        stores: () => stores,
      },
      data.listing,
      {
        size: () => limit(settings),
        filter,
        table: table ? () => settings.table[table] : undefined,
        extensions,
      },
    );
    return { feed, selection: new Selection(feed) };
  }

  function open(data: Data<T>, inputs?: { filter: () => F }) {
    const { url } = spec;
    if (url) {
      const filter = new UrlState(url);
      return { ...build(data, () => filter.current), filter };
    }
    if (inputs) {
      const filter: Filter<F> = {
        get current() {
          return inputs.filter();
        },
      };
      return { ...build(data, inputs.filter), filter };
    }
    return build(data, () => undefined);
  }

  return { limit, read, open };
}
