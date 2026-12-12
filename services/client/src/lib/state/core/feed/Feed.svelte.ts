import { watch } from 'runed';

import { SvelteSet } from 'svelte/reactivity';

import { SkeletonManager } from '@slink/lib/state/core/SkeletonConfig.svelte';
import { Entities } from '@slink/lib/state/core/entities.svelte';
import { Resource } from '@slink/lib/state/core/resource.svelte';
import { Store } from '@slink/lib/state/entity/store.svelte';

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
export type Initial<T, Data = object> = Data & {
  listing: Listing<T> | null;
};

export type Extension<T extends object, F> = (feed: Feed<T, F>) => () => void;

export type Shared<T> = {
  readonly now: number;
  view(id: string, row: T): T | undefined;
  settle(ids: Iterable<string>, since: number): void;
};

export type Source<T, F> = {
  key: (item: T) => string;
  paging: Paging;
  load: (query: Query, filter: F, signal: AbortSignal) => Promise<Listing<T>>;
  stores?: () => Shared<T>[];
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
type Previous = { chunks: Resource<Chunk>[]; sticky: boolean };

function span({ from, to }: Range) {
  return Array.from({ length: to - from + 1 }, (_, index) => from + index);
}

export class Feed<T extends object, F = undefined> {
  private readonly entities: Entities<T>;
  readonly skeleton = new SkeletonManager();
  private readonly local = new Store<T>();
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
    return new Map<number, Resource<Chunk>>();
  });
  private previous = $state.raw<Previous>({ chunks: [], sticky: false });
  private filled = 0;

  readonly shown = $derived(
    span(this.range).map((number) => this.chunk(number)),
  );
  readonly status = $derived(Resource.all(this.shown));
  readonly busy = $derived(this.status.loading || this.jobs.size > 0);
  private readonly visible = $derived.by(() => {
    const settled = this.shown.some((chunk) => chunk.value !== undefined);
    const failed = this.previous.sticky && this.status.error !== undefined;
    if (!settled && (this.status.loading || failed)) {
      return this.previous.chunks;
    }
    return this.shown;
  });
  private readonly rows = $derived.by(() =>
    this.entities.pick(this.visible.flatMap((chunk) => chunk.value?.ids ?? [])),
  );
  readonly items = $derived.by(() =>
    this.rows.flatMap((row) => this.view(row) ?? []),
  );
  private readonly holes = $derived(this.rows.length - this.items.length);
  readonly pages = $derived.by(() => {
    const { size } = this.query;
    const last = this.visible.at(-1)?.value;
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

  constructor(
    source: Source<T, F>,
    initial: Listing<T> | null,
    inputs: Inputs<T, F>,
  ) {
    this.source = source;
    this.inputs = inputs;
    this.paging = source.paging;
    this.entities = new Entities(source.key);
    this.stores = [this.local, ...(source.stores?.() ?? [])];
    this.query = $state.raw({ filter: this.filter, size: this.size });
    if (initial) {
      this.seed(initial, this.mark());
      this.skeleton.reset(false);
    } else {
      this.skeleton.reset();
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
        this.filled = holes;
        this.paging.fill(this.shown);
      },
    );
    watch(
      () => this.status.loading,
      (loading) => {
        if (!loading) return this.skeleton.finish();
        this.skeleton.cancel();
        if (!this.items.length) this.skeleton.start();
      },
      { lazy: true },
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
      this.skeleton.reset(false);
    };
  }

  id(item: T) {
    return this.source.key(item);
  }

  get more() {
    return this.paging.more(this.visible.at(-1)?.value, this.query.size);
  }

  get ready() {
    return this.shown.every((chunk) => chunk.ready);
  }

  get replacing() {
    return this.status.loading && this.visible !== this.shown;
  }

  get isEmpty() {
    return this.ready && !this.items.length && !this.skeleton.isVisible;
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

  mark() {
    const marks = this.stores.map((store) => store.now);
    return (ids: readonly string[]) => {
      this.stores.forEach((store, index) => store.settle(ids, marks[index]));
    };
  }

  next = () => {
    if (!this.ready || !this.more) return;
    const resource = this.fresh(this.range.to + 1);
    this.range = { ...this.range, to: this.range.to + 1 };
    return resource.run();
  };

  page = (number: number) => {
    const { from, to } = this.range;
    if (from === number && to === number && this.status.loading) return;
    this.previous = { chunks: this.visible, sticky: true };
    const resource = this.fresh(number);
    this.range = { from: number, to: number };
    return resource.run();
  };

  restart = () => this.reset({ ...this.query });

  clear() {
    this.previous = { chunks: [], sticky: false };
    this.query = { filter: this.filter, size: this.size };
  }

  refresh = () => this.status.run();

  retry = () =>
    Promise.all(
      this.shown.filter((chunk) => chunk.failed).map((chunk) => chunk.run()),
    );

  remove(ids: readonly string[]) {
    this.local.remove(ids);
  }

  seed(listing: Listing<T>, settle?: (ids: readonly string[]) => void) {
    const ids = this.entities.merge(listing.data);
    settle?.(ids);
    const limit = Math.max(ids.length, this.query.size);
    const chunk: Chunk = { query: { page: 1, limit }, meta: listing.meta, ids };
    const resource = new Resource(
      (signal) => this.read(1, signal, limit),
      chunk,
    );
    this.chunks = new Map([[1, resource]]);
    this.range = { from: 1, to: 1 };
  }

  private reset(query: Settings<F>) {
    this.previous = { chunks: this.visible, sticky: false };
    this.query = query;
  }

  private fresh(number: number) {
    const resource = new Resource((signal) => this.read(number, signal));
    this.chunks = new Map(this.chunks).set(number, resource);
    return resource;
  }

  private view(row: T) {
    const id = this.id(row);
    return this.stores.reduce<T | undefined>(
      (current, store) => current && store.view(id, current),
      row,
    );
  }

  private chunk(number: number) {
    const resource =
      this.chunks.get(number) ??
      new Resource((signal) => this.read(number, signal));
    this.chunks.set(number, resource);
    return resource;
  }

  private async read(
    number: number,
    signal: AbortSignal,
    limit = this.query.size,
  ): Promise<Chunk> {
    const settle = this.mark();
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
  }
}
