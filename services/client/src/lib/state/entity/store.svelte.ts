import { SvelteMap } from 'svelte/reactivity';

import { type DeepPartial, deepMerge } from '@slink/utils/object/deepMerge';

type Edit<T> = { changes: DeepPartial<T>; at: number };

export class Store<T extends object> {
  private readonly edits = new SvelteMap<string, Edit<T>>();
  private readonly removed = new SvelteMap<string, number>();
  private clock = 0;

  get now() {
    return this.clock;
  }

  patch(id: string, changes: DeepPartial<T>) {
    const edit = this.edits.get(id);
    let merged = changes;
    if (edit) merged = deepMerge(edit.changes, changes);
    this.edits.set(id, { changes: merged, at: this.clock++ });
  }

  remove(ids: Iterable<string>) {
    for (const id of ids) {
      this.removed.set(id, this.clock++);
      this.edits.delete(id);
    }
  }

  has(id: string) {
    return !this.removed.has(id);
  }

  edit(id: string) {
    return this.edits.get(id)?.changes;
  }

  view(id: string, row: T): T | undefined {
    if (!this.has(id)) return;
    const changes = this.edit(id);
    if (!changes) return row;
    return deepMerge(row, changes);
  }

  apply(rows: readonly (T & { id: string })[]): T[] {
    return rows.flatMap((row) => this.view(row.id, row) ?? []);
  }

  settle(ids: Iterable<string>, since: number) {
    for (const id of ids) {
      const edit = this.edits.get(id);
      if (edit && edit.at < since) this.edits.delete(id);
      const removed = this.removed.get(id);
      if (removed !== undefined && removed < since) this.removed.delete(id);
    }
  }
}
