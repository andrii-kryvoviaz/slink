import { SvelteMap } from 'svelte/reactivity';

export class Entities<T extends object> {
  private readonly rows = new SvelteMap<string, T>();

  constructor(private readonly id: (item: T) => string) {}

  merge(items: readonly T[]): string[] {
    return items.map((item) => {
      const id = this.id(item);
      this.rows.set(id, item);
      return id;
    });
  }

  pick(ids: Iterable<string>): T[] {
    const seen = new Set<string>();
    const picked: T[] = [];
    for (const id of ids) {
      if (seen.has(id)) continue;
      seen.add(id);
      const row = this.rows.get(id);
      if (row) picked.push(row);
    }
    return picked;
  }

  get(id: string) {
    return this.rows.get(id);
  }

  has(id: string) {
    return this.rows.has(id);
  }
}
