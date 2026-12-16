import { SvelteMap } from 'svelte/reactivity';

import { type DeepPartial, deepMerge } from '@slink/utils/object/deepMerge';

type Edit<T> = { changes: DeepPartial<T>; at: number };

type Row<T> = { read: number; edits: Edit<T>[] } & (
  { kind: 'full'; value: T } | { kind: 'partial'; value: DeepPartial<T> }
);

export class Store<T extends object> {
  private readonly rows = new SvelteMap<string, Row<T>>();
  private readonly intents = new SvelteMap<string, DeepPartial<T>>();
  private readonly removed = new SvelteMap<string, number>();
  private readonly references = new Map<string, number>();
  private readonly reads = new Set<number>();
  private readonly unused = new Set<string>();
  private navigation?: () => void;
  private clock = 0;
  private seed = 0;

  constructor(private readonly project: (value: T) => T = (value) => value) {}

  mark() {
    return ++this.clock;
  }

  get initial() {
    return this.seed;
  }

  navigate() {
    this.navigation?.();
    const read = this.read();
    this.seed = read.at;
    this.navigation = read.close;
  }

  read() {
    const at = this.mark();
    this.reads.add(at);
    let active = true;
    return {
      at,
      close: () => {
        if (!active) return;
        active = false;
        this.reads.delete(at);
        for (const id of this.unused) this.collect(id);
      },
    };
  }

  finish(at: number) {
    if (at !== this.seed) return;
    const close = this.navigation;
    this.navigation = undefined;
    close?.();
  }

  patch(id: string, changes: DeepPartial<T>) {
    const row: Row<T> = this.rows.get(id) ?? {
      kind: 'partial',
      value: {},
      read: 0,
      edits: [],
    };
    const edits = row.edits.filter((edit) => !covers(changes, edit.changes));
    edits.push({ changes, at: this.mark() });
    this.rows.set(id, { ...row, edits });
    this.collect(id);
  }

  remove(ids: Iterable<string>) {
    for (const id of ids) {
      this.removed.set(id, this.mark());
      this.rows.delete(id);
      this.intents.delete(id);
      this.collect(id);
    }
  }

  has(id: string) {
    return !this.removed.has(id);
  }

  edit(id: string): DeepPartial<T> | undefined {
    const snapshot = this.snapshot(id);
    if (snapshot) return snapshot;
    const row = this.rows.get(id);
    let value = row?.value;
    for (const edit of row?.edits ?? []) {
      if (value) value = deepMerge(value, edit.changes);
      else value = edit.changes;
    }
    const intent = this.intents.get(id);
    if (intent && value) return deepMerge(value, intent);
    return intent ?? value;
  }

  pending(id: string) {
    return this.intents.has(id);
  }

  retain(ids: Iterable<string>) {
    for (const id of ids)
      this.references.set(id, (this.references.get(id) ?? 0) + 1);
  }

  release(ids: Iterable<string>) {
    for (const id of ids) {
      this.references.set(id, Math.max(0, (this.references.get(id) ?? 0) - 1));
      this.collect(id);
    }
  }

  private collect(id: string) {
    if ((this.references.get(id) ?? 0) > 0 || this.pending(id)) return;
    const row = this.rows.get(id);
    const at = Math.max(
      row?.read ?? 0,
      this.removed.get(id) ?? 0,
      ...(row?.edits.map((edit) => edit.at) ?? []),
    );
    if ([...this.reads].some((read) => read < at)) {
      this.unused.add(id);
      return;
    }
    this.rows.delete(id);
    this.removed.delete(id);
    this.references.delete(id);
    this.unused.delete(id);
  }

  begin(id: string, changes: DeepPartial<T>) {
    if (this.pending(id) || !this.has(id)) return;
    this.intents.set(id, changes);
    let active = true;

    const finish = () => {
      active = false;
      this.intents.delete(id);
      this.collect(id);
    };

    return {
      commit: (value: DeepPartial<T> = changes) => {
        if (!active) return;
        this.patch(id, value);
        finish();
      },
      revert: () => {
        if (!active) return;
        finish();
      },
    };
  }

  view(id: string, row: T): T | undefined {
    if (!this.has(id)) return;
    const snapshot = this.snapshot(id);
    if (snapshot) return snapshot;
    const changes = this.edit(id);
    if (!changes) return row;
    return deepMerge(row, changes);
  }

  apply(rows: readonly (T & { id: string })[]): T[] {
    return rows.flatMap((row) => this.view(row.id, row) ?? []);
  }

  accept(id: string, value: T, since: number) {
    this.finish(since);
    const row = this.rows.get(id);
    const removed = this.removed.get(id);
    if (row && row.read > since) return;
    if (removed !== undefined && removed > since) return;
    this.removed.delete(id);
    this.rows.set(id, {
      kind: 'full',
      value: this.project(value),
      read: since,
      edits: row?.edits.filter((edit) => edit.at > since) ?? [],
    });
  }

  snapshot(id: string) {
    const row = this.rows.get(id);
    if (row?.kind !== 'full') return;
    const snapshot = row.edits.reduce(
      (value, edit) => deepMerge(value, edit.changes),
      row.value,
    );
    const intent = this.intents.get(id);
    if (intent) return deepMerge(snapshot, intent);
    return snapshot;
  }

  merge(id: string, value: DeepPartial<T>, since: number) {
    this.finish(since);
    const row: Row<T> = this.rows.get(id) ?? {
      kind: 'partial',
      value: {},
      read: 0,
      edits: [],
    };
    if (row.read > since) return;
    const removed = this.removed.get(id);
    if (removed !== undefined && removed > since) return;
    this.removed.delete(id);
    const edits = row.edits.filter(
      (edit) => edit.at > since || !covers(value, edit.changes),
    );
    edits.push({ changes: value, at: since });
    edits.sort((left, right) => left.at - right.at);
    this.rows.set(id, { ...row, edits });
  }
}

function object(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

function covers(next: unknown, previous: unknown): boolean {
  if (!object(next) || !object(previous)) return true;
  return Object.entries(previous).every(
    ([key, value]) => Object.hasOwn(next, key) && covers(next[key], value),
  );
}
