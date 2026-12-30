import type { Options } from '@slink/lib/services/upload/Session';
import { close, signal } from '@slink/lib/state';
import { Batch } from '@slink/lib/state/upload/Batch.svelte';

export class Queue {
  private readonly session = signal();
  private readonly active = new Set<Batch>();

  constructor() {
    close(() => {
      for (const batch of this.active) batch.cancel();
      this.active.clear();
    });
  }

  create(files: File[], options: Options) {
    this.session.throwIfAborted();
    return new Batch(files, options);
  }

  async run(batch: Batch, options: { retry?: boolean } = {}) {
    this.session.throwIfAborted();
    if (this.active.has(batch)) return [];
    this.active.add(batch);
    try {
      return await batch.run(options);
    } finally {
      this.active.delete(batch);
    }
  }
}
