import { SvelteSet } from 'svelte/reactivity';

type Source<T> = { get(id: string): T | undefined };

export class Selection<T extends object> {
  private readonly source: Source<T>;
  private readonly ids = new SvelteSet<string>();
  private mode = $state(false);
  private revision = 0;

  get version() {
    return this.revision;
  }

  readonly keys = $derived.by(() =>
    [...this.ids].filter((id) => this.source.get(id) !== undefined),
  );
  readonly items = $derived.by(() =>
    this.keys.flatMap((id) => this.source.get(id) ?? []),
  );
  readonly count = $derived(this.keys.length);

  constructor(source: Source<T>) {
    this.source = source;
  }

  get selecting() {
    return this.mode;
  }

  has(id: string) {
    return this.ids.has(id) && this.source.get(id) !== undefined;
  }

  select(id: string) {
    this.mode = true;
    this.toggle(id);
  }

  toggle(id: string) {
    this.revision++;
    if (this.has(id)) this.ids.delete(id);
    else this.ids.add(id);
    if (!this.count) this.mode = false;
  }

  all(ids: readonly string[]) {
    this.revision++;
    this.ids.clear();
    for (const id of ids) this.ids.add(id);
  }

  clear() {
    this.revision++;
    this.ids.clear();
  }

  exit() {
    this.revision++;
    this.ids.clear();
    this.mode = false;
  }
}
