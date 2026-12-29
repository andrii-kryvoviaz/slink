import { SvelteMap } from 'svelte/reactivity';

export type Status = 'checked' | 'partial' | 'unchecked';
export type Selection<T> = {
  state(id: string): Status;
  toggle(item: T): void | Promise<void>;
  pending?(id: string): boolean;
};

type Intent = 'original' | 'add' | 'remove';
type Edit<T> = { kind: 'add'; item: T } | { kind: 'remove' };
type Counts = { counts: ReadonlyMap<string, number>; total: number };
export type Changes<T> = {
  added: readonly T[];
  removed: readonly string[];
};

const transitions = {
  checked: { original: 'remove', add: 'remove', remove: 'original' },
  partial: { original: 'add', add: 'remove', remove: 'original' },
  unchecked: { original: 'add', add: 'original', remove: 'original' },
} as const satisfies Record<Status, Record<Intent, Intent>>;

export function assignment<T extends { id: string }>(
  current: readonly T[] | undefined,
  { added, removed }: Changes<T>,
): T[] {
  const excluded = new Set(removed);
  const items = (current ?? []).filter(({ id }) => !excluded.has(id));
  const ids = new Set(items.map(({ id }) => id));
  for (const item of added) {
    if (ids.has(item.id)) continue;
    ids.add(item.id);
    items.push(item);
  }
  return items;
}

export function change<T extends { id: string }>(
  item: T,
  add: boolean,
): Changes<T> {
  if (add) return { added: [item], removed: [] };
  return { added: [], removed: [item.id] };
}

export class Draft<T extends { id: string }> implements Selection<T> {
  private readonly edits = new SvelteMap<string, Edit<T>>();

  constructor(
    private readonly source: () => Counts,
    private readonly commit: (changes: Changes<T>) => Promise<unknown>,
  ) {}

  get added(): T[] {
    return [...this.edits.values()].flatMap((edit) =>
      edit.kind === 'add' ? [edit.item] : [],
    );
  }

  get removed(): string[] {
    return [...this.edits].flatMap(([id, edit]) =>
      edit.kind === 'remove' ? [id] : [],
    );
  }

  get dirty() {
    return this.edits.size > 0;
  }

  private original(id: string): Status {
    const { counts, total } = this.source();
    const count = counts.get(id) ?? 0;
    if (count === 0) return 'unchecked';
    if (count === total) return 'checked';
    return 'partial';
  }

  state(id: string): Status {
    const edit = this.edits.get(id);
    if (edit?.kind === 'add') return 'checked';
    if (edit?.kind === 'remove') return 'unchecked';
    return this.original(id);
  }

  toggle(item: T) {
    const { id } = item;
    const current = this.edits.get(id)?.kind ?? 'original';
    const next = transitions[this.original(id)][current];
    if (next === 'add') this.edits.set(id, { kind: next, item });
    else if (next === 'remove') this.edits.set(id, { kind: next });
    else this.edits.delete(id);
  }

  reset() {
    this.edits.clear();
  }

  async apply() {
    if (!this.dirty) return;
    const edits = new Map(this.edits);
    await this.commit({ added: this.added, removed: this.removed });
    for (const [id, edit] of edits) {
      if (this.edits.get(id) === edit) this.edits.delete(id);
    }
  }
}
