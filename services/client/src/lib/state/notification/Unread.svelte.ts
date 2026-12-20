import { ApiClient } from '@slink/api';

import { graceful } from '@slink/utils/async/graceful';

export class Unread {
  private value = $state(0);
  private pending?: symbol;
  private revision = 0;
  private readonly writes = new Set<Promise<unknown>>();

  get count() {
    return this.value;
  }

  async read<T>(read: () => Promise<T>, signal: AbortSignal, unread: boolean) {
    if (unread && this.writes.size) {
      await Promise.allSettled(this.writes);
      signal.throwIfAborted();
    }
    const revision = this.revision;
    let response = await read();
    if (!signal.aborted && revision !== this.revision) response = await read();
    if (!signal.aborted) void this.refresh();
    return response;
  }

  refresh = async () => {
    const request = Symbol();
    this.pending = request;
    if (this.writes.size) return;

    const result = await graceful(
      () => ApiClient.notification.getUnreadCount(),
      null,
    );
    if (this.pending !== request || this.writes.size) return;
    this.cancel();
    if (result) this.value = result.count;
  };

  async write<T>(write: Promise<T>, apply: (result: T) => number | 'all') {
    this.writes.add(write);
    try {
      const read = apply(await write);
      if (read === 'all') {
        this.revision += 1;
        this.cancel();
        this.value = 0;
      } else {
        this.value = Math.max(0, this.value - read);
      }
    } finally {
      this.writes.delete(write);
      if (!this.writes.size && this.pending) void this.refresh();
    }
  }

  cancel = () => {
    this.pending = undefined;
  };
}
