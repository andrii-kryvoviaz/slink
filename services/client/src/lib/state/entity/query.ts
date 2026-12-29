import { onDestroy } from 'svelte';

import { watch } from '@slink/lib/state/core/watch.svelte';
import { initializing } from '@slink/lib/state/scope';

import type { DeepPartial } from '@slink/utils/object/deepMerge';

import type { Store } from './store.svelte';

export class Query<T extends object> {
  private ids = new Set<string>();
  private revision = 0;
  private active = true;
  private readonly reads = new Set<() => void>();

  constructor(
    readonly store: Store<T>,
    source?: () => string,
  ) {
    const cleanup = () => {
      this.active = false;
      for (const close of this.reads) close();
      this.reads.clear();
      this.store.release(this.ids);
    };
    const owner = initializing();
    if (owner) owner.close(cleanup);
    else onDestroy(cleanup);
    if (source) {
      this.track([source()]);
      watch(source, (id) => this.track([id]), { lazy: true });
    }
  }

  read(initial = false) {
    const at = this.store.initial;
    const read = initial
      ? {
          at,
          close: () => this.store.finish(at),
        }
      : this.store.read();
    this.reads.add(read.close);
    return {
      at: read.at,
      close: () => {
        this.reads.delete(read.close);
        read.close();
      },
    };
  }

  retain(ids: readonly string[]) {
    const added: string[] = [];
    for (const id of ids) {
      if (this.ids.has(id)) continue;
      this.ids.add(id);
      added.push(id);
    }
    this.store.retain(added);
  }

  async run<Result extends { data: (T & { id: string })[] }>(
    load: () => Promise<Result>,
  ) {
    const read = this.read();
    const mark = read.at;
    this.revision = mark;
    try {
      const response = await load();
      if (this.active && this.revision === mark) {
        this.track(response.data.map(({ id }) => id));
        for (const row of response.data) this.store.accept(row.id, row, mark);
      }
      return response;
    } finally {
      read.close();
    }
  }

  seed(rows: readonly (T & { id: string })[]) {
    const read = this.read(true);
    this.track(rows.map(({ id }) => id));
    for (const row of rows) this.store.accept(row.id, row, read.at);
    read.close();
  }

  private track(ids: readonly string[]) {
    const next = new Set(ids);
    this.store.retain([...next].filter((id) => !this.ids.has(id)));
    this.store.release([...this.ids].filter((id) => !next.has(id)));
    this.ids = next;
  }

  merge(id: string, value: DeepPartial<T>) {
    this.track([id]);
    this.store.merge(id, value, this.store.initial);
  }
}
