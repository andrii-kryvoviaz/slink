import { SvelteSet } from 'svelte/reactivity';

import { Entities } from '@slink/lib/state/core/entities.svelte';
import {
  type Deferred,
  type Reader,
  defer,
} from '@slink/lib/state/core/operation';
import {
  type Read,
  all,
  resource,
} from '@slink/lib/state/core/resource.svelte';
import { watch } from '@slink/lib/state/core/watch.svelte';
import { Overlay } from '@slink/lib/state/entity/overlay.svelte';

import { Late } from '@slink/utils/async/late';
import type { DeepPartial } from '@slink/utils/object/deepMerge';
import { same } from '@slink/utils/object/same';

import {
  type Chunk,
  type Metadata,
  type Paging,
  type Query,
  limits,
} from './paging';

export const timing = { search: 300 } as const;

export type Listing<T> = { data: T[]; meta: Metadata };
export type Seed<T> = Listing<T> | Late<Listing<T> | null> | null;
export type Initial<T, Data = object> = Data & { listing: Seed<T> };

export type Extension<T extends object, F> = (feed: Feed<T, F>) => () => void;

export type Shared<T> = {
  mark(initial?: boolean): { at: number; close(): void };
  readonly initial: number;
  view(id: string, row: T): T | undefined;
  accept(id: string, row: T, since: number): void;
  retain(ids: readonly string[]): void;
};

export type Source<T, F> = {
  key: (item: T) => string;
  paging: Paging;
  load: (query: Query, filter: F, signal: AbortSignal) => Promise<Listing<T>>;
  stores?: () => Shared<T>[];
  after?: number;
};

export type Table = {
  pageSize: number;
  columnVisibility: Record<string, boolean>;
};

export type Inputs<T extends object, F> = {
  size?: () => number;
  filter: () => F;
  table?: () => Table;
  extensions?: Extension<T, F>[];
};

type Settings<F> = { filter: F; size: number };
type Range = { from: number; to: number };
type Previous = { pages: Chunk[]; sticky: boolean };

function span({ from, to }: Range) {
  return Array.from({ length: to - from + 1 }, (_, index) => from + index);
}

export class Feed<T extends object, F = undefined> {
  private readonly entities: Entities<T>;
  private readonly delay: Reader<undefined, Chunk, Deferred>;
  private readonly local = new Overlay<T>();
  private readonly stores: Shared<T>[];
  private readonly jobs = new SvelteSet<Promise<unknown>>();
  private readonly source: Source<T, F>;
  private readonly inputs: Inputs<T, F>;
  private readonly paging: Paging;
  private query: Settings<F>;

  private range = $derived.by<Range>(() => {
    void this.query;
    return { from: 1, to: 1 };
  });
  private chunks = $derived.by(() => {
    void this.query;
    return new Map<number, Read<Chunk>>();
  });
  private previous = $state.raw<Previous>({ pages: [], sticky: false });
  private filled = 0;

  readonly shown = $derived(
    span(this.range).map((number) => this.chunk(number)),
  );
  readonly status = $derived(all(this.shown));
  readonly busy = $derived(this.status.loading || this.jobs.size > 0);
  private readonly fallback = $derived.by(() => {
    const settled = this.shown.some((chunk) => chunk.value !== undefined);
    const failed = this.previous.sticky && this.status.error !== undefined;
    return !settled && (this.status.loading || failed);
  });
  private readonly loaded = $derived.by(() => {
    if (this.fallback) return this.previous.pages;
    return this.shown.flatMap((chunk) => chunk.value ?? []);
  });
  private readonly rows = $derived.by(() =>
    this.entities.pick(this.loaded.flatMap((page) => page.ids)),
  );
  readonly items = $derived.by(() =>
    this.rows.flatMap((row) => this.view(row) ?? []),
  );
  private readonly holes = $derived(this.rows.length - this.items.length);
  readonly pages = $derived.by(() => {
    const { size } = this.query;
    const last = this.loaded.at(-1);
    const total = last?.meta.total ?? 0;
    const currentPage = last?.query.page ?? this.range.to;
    return {
      size,
      total,
      nextCursor: last?.meta.nextCursor,
      currentPage,
      totalPages: Math.max(1, Math.ceil(total / size)),
      canPrevPage: currentPage > 1,
      canNextPage: this.more,
    };
  });

  constructor(source: Source<T, F>, initial: Seed<T>, inputs: Inputs<T, F>) {
    this.source = source;
    this.inputs = inputs;
    this.paging = source.paging;
    this.entities = new Entities(source.key);
    this.stores = source.stores?.() ?? [];
    this.query = $state.raw({ filter: this.filter, size: this.size });
    this.delay = defer({ after: source.after, late: initial instanceof Late });
    if (initial instanceof Late) {
      this.wait(initial);
    } else if (initial) {
      this.seed(initial, this.mark(true));
    } else {
      this.mark(true).close();
    }
    watch(
      () => ({ filter: this.filter, size: this.size }),
      (next) => {
        const { filter, size } = this.query;
        if (next.size !== size || !same(next.filter, filter)) this.reset(next);
      },
      { lazy: true },
    );
    watch(
      () => ({ holes: this.holes, busy: this.busy }),
      ({ holes, busy }) => {
        if (holes < this.filled) this.filled = holes;
        if (busy || holes <= this.filled) return;
        const missing = holes - this.filled;
        this.filled = holes;
        this.paging.fill({
          shown: this.shown,
          missing,
          more: this.more,
          grow: this.grow,
        });
      },
    );
  }

  get size() {
    return this.inputs.size?.() ?? limits.page;
  }

  get filter() {
    return this.inputs.filter();
  }

  get table() {
    return this.inputs.table?.();
  }

  connect() {
    const watching = $effect.root(() => {
      $effect(() => void this.items);
    });
    const stops = (this.inputs.extensions ?? []).map((extension) =>
      extension(this),
    );
    return () => {
      for (const stop of stops) stop();
      watching();
    };
  }

  id(item: T) {
    return this.source.key(item);
  }

  get more() {
    return this.paging.more(this.loaded.at(-1), this.query.size);
  }

  get ready() {
    return this.shown.every((chunk) => chunk.ready);
  }

  get replacing() {
    return this.status.loading && this.fallback;
  }

  get late() {
    return this.delay.state.late;
  }

  get isEmpty() {
    return this.ready && !this.items.length && !this.late;
  }

  get(id: string) {
    const row = this.entities.get(id);
    if (row) return this.view(row);
  }

  has(id: string) {
    return this.get(id) !== undefined;
  }

  update = (id: string, changes: DeepPartial<T>) =>
    this.local.patch(id, changes);

  track(job: Promise<unknown>) {
    this.jobs.add(job);
    const done = () => void this.jobs.delete(job);
    job.then(done, done);
  }

  mark(initial = false) {
    const local = this.local.mark();
    const marks = this.stores.map((store) => store.mark(initial));
    const settle = (ids: readonly string[]) => {
      this.local.settle(ids, local);
      for (const store of this.stores) store.retain(ids);
      for (const id of ids) {
        const row = this.entities.get(id);
        if (!row) continue;
        this.stores.forEach((store, index) =>
          store.accept(id, row, marks[index].at),
        );
      }
    };
    return Object.assign(settle, {
      close: () => {
        for (const mark of marks) mark.close();
      },
    });
  }

  next = () => this.grow(this.query.size);

  private grow = (limit: number) => {
    if (!this.ready || !this.more) return;
    const number = this.range.to + 1;
    const value = this.fresh(number, this.request(number, limit));
    this.range = { ...this.range, to: number };
    return value.run();
  };

  page = (number: number) => {
    const { from, to } = this.range;
    if (from === number && to === number && this.status.loading) return;
    this.previous = { pages: this.loaded, sticky: true };
    const value = this.fresh(number, this.deferred(number));
    this.range = { from: number, to: number };
    return value.run();
  };

  restart = () => this.reset({ ...this.query });

  clear() {
    this.previous = { pages: [], sticky: false };
    this.query = { filter: this.filter, size: this.size };
  }

  refresh = () => this.status.run();

  retry = () => this.status.retry();

  remove(ids: readonly string[]) {
    this.local.remove(ids);
  }

  seed(
    listing: Listing<T>,
    settle?: { (ids: readonly string[]): void; close(): void },
    carried: readonly string[] = [],
  ) {
    const fresh = this.entities.merge(listing.data);
    settle?.(fresh);
    settle?.close();
    const ids = [...new Set([...fresh, ...carried])];
    const limit = Math.max(ids.length, this.query.size);
    const chunk: Chunk = { query: { page: 1, limit }, meta: listing.meta, ids };
    const value = resource(
      () => undefined,
      (signal) => this.read(1, signal, limit),
      chunk,
    ).pipe(this.delay);
    this.chunks = new Map([[1, value]]);
    this.range = { from: 1, to: 1 };
  }

  private wait(late: Late<Listing<T> | null>) {
    let pending: Late<Listing<T> | null> | undefined = late;
    const value = resource(
      () => undefined,
      async (signal) => {
        const current = pending;
        pending = undefined;
        if (!current) return this.read(1, signal);
        const chunk = await this.stream(current.promise, signal);
        return chunk ?? this.read(1, signal);
      },
    ).pipe(this.delay);
    this.chunks = new Map([[1, value]]);
  }

  private async stream(
    promise: Promise<Listing<T> | null>,
    signal: AbortSignal,
  ): Promise<Chunk | undefined> {
    const settle = this.mark(true);
    try {
      const listing = await promise;
      signal.throwIfAborted();
      if (!listing) return;
      const ids = this.entities.merge(listing.data);
      settle(ids);
      const query = this.paging.query(1, undefined, this.query.size);
      return { query, meta: listing.meta, ids };
    } finally {
      settle.close();
    }
  }

  private reset(query: Settings<F>) {
    this.previous = { pages: this.loaded, sticky: false };
    this.query = query;
  }

  private fresh(number: number, value: Read<Chunk>) {
    this.chunks = new Map(this.chunks).set(number, value);
    return value;
  }

  private request(number: number, limit = this.query.size) {
    return resource(
      () => undefined,
      (signal) => this.read(number, signal, limit),
    );
  }

  private deferred(number: number) {
    const value = this.request(number);
    if (this.previous.pages.some((page) => page.ids.length)) return value;
    return value.pipe(this.delay);
  }

  private view(row: T) {
    const id = this.id(row);
    const current = this.stores.reduce<T | undefined>(
      (current, store) => current && store.view(id, current),
      row,
    );
    if (current) return this.local.view(id, current);
  }

  private chunk(number: number) {
    const value = this.chunks.get(number) ?? this.deferred(number);
    this.chunks.set(number, value);
    return value;
  }

  private async read(
    number: number,
    signal: AbortSignal,
    limit = this.query.size,
  ): Promise<Chunk> {
    const settle = this.mark();
    try {
      const { filter, size } = this.query;
      const before = this.chunks.get(number - 1)?.value;
      const query = this.paging.query(number, before, limit);
      const { data, meta } = await this.source.load(query, filter, signal);
      signal.throwIfAborted();
      const ids = this.entities.merge(data);
      settle(ids);
      if (!ids.length && number > 1 && number === this.range.from) {
        const last = Math.max(1, Math.ceil(meta.total / size));
        void this.page(Math.min(number - 1, last));
      }
      return { query, meta, ids };
    } finally {
      settle.close();
    }
  }
}
