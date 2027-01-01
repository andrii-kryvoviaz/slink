import type { Options } from '@slink/lib/services/upload/Session';
import { Item } from '@slink/lib/state/upload/Item.svelte';

const ids = (items: Item[]) => items.flatMap((item) => item.media ?? []);

export class Batch {
  readonly items: Item[];

  constructor(
    files: File[],
    readonly options: Options,
  ) {
    this.items = files.map((file) => new Item(file));
  }

  get pending() {
    return this.items.some((item) => item.active);
  }

  get completed() {
    return this.items.filter((item) => item.completed);
  }

  get failed() {
    return this.items.filter((item) => item.failed);
  }

  get ids() {
    return ids(this.items);
  }

  async run(options: { retry?: boolean }) {
    const items = this.items.filter((item) => {
      if (options.retry) return item.failed;
      return item.pending;
    });
    await Promise.all(items.map((item) => item.run(this.options)));
    return ids(items);
  }

  cancel() {
    for (const item of this.items) item.cancel();
  }
}
