import { SvelteMap } from 'svelte/reactivity';

import { type DeepPartial, deepMerge } from '@slink/utils/object/deepMerge';

export class Overlay<T extends object> {
  private readonly edits = new SvelteMap<
    string,
    { value: DeepPartial<T>; at: number }
  >();
  private readonly removed = new SvelteMap<string, number>();
  private clock = 0;

  mark() {
    return ++this.clock;
  }

  patch(id: string, value: DeepPartial<T>) {
    const previous = this.edits.get(id);
    if (previous) value = deepMerge(previous.value, value);
    this.edits.set(id, { value, at: this.mark() });
  }

  remove(ids: readonly string[]) {
    for (const id of ids) {
      this.removed.set(id, this.mark());
      this.edits.delete(id);
    }
  }

  view(id: string, row: T) {
    if (this.removed.has(id)) return;
    const edit = this.edits.get(id);
    if (edit) return deepMerge(row, edit.value);
    return row;
  }

  settle(ids: readonly string[], since: number) {
    for (const id of ids) {
      const edit = this.edits.get(id);
      if (edit && edit.at < since) this.edits.delete(id);
      const removed = this.removed.get(id);
      if (removed !== undefined && removed < since) this.removed.delete(id);
    }
  }
}
