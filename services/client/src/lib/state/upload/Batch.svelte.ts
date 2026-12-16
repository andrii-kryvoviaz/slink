import type {
  ChunkedUpload,
  UploadItem,
} from '@slink/lib/services/ChunkedUpload';
import { ChunkedUpload as Transfer } from '@slink/lib/services/ChunkedUpload';
import { randomId } from '@slink/lib/utils/string/randomId';

export interface Options {
  tagIds: string[];
  collectionIds: string[];
}

export class Batch {
  readonly items: UploadItem[] = $state([]);
  private readonly transfers = new Map<string, ChunkedUpload>();

  constructor(
    files: File[],
    readonly options: Options,
  ) {
    this.items = files.map((file) => ({
      file,
      id: randomId('upload'),
      status: 'pending',
      progress: 0,
    }));
  }

  get pending() {
    return this.items.some(
      (item) => item.status === 'pending' || item.status === 'uploading',
    );
  }

  get completed() {
    return this.items.filter((item) => item.status === 'completed');
  }

  get failed() {
    return this.items.filter((item) => item.status === 'error');
  }

  get ids() {
    return this.completed.flatMap((item) =>
      item.result ? [item.result.id] : [],
    );
  }

  async run(options: { retry?: boolean }) {
    const items = this.items.filter((item) => {
      if (options.retry) return item.status === 'error';
      return item.status === 'pending';
    });
    for (const item of items) {
      item.status = 'pending';
      item.progress = 0;
      item.error = undefined;
      item.errorDetails = undefined;
    }
    await Promise.allSettled(
      items.map(async (item) => {
        let transfer = this.transfers.get(item.id);
        if (!transfer) {
          transfer = new Transfer(item);
          this.transfers.set(item.id, transfer);
        }
        try {
          await transfer.run(this.options);
        } finally {
          if (item.status !== 'error') this.transfers.delete(item.id);
        }
      }),
    );
    return items.filter((item) => item.status === 'completed');
  }

  cancel() {
    for (const transfer of this.transfers.values()) transfer.cancel();
    this.transfers.clear();
    for (const item of this.items) {
      if (item.status === 'pending' || item.status === 'uploading')
        item.status = 'cancelled';
    }
  }
}
