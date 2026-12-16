import type { UploadItem } from '@slink/lib/services/ChunkedUpload';

type Getter<T> = () => T;

export class Progress {
  private _items: Getter<UploadItem[]>;

  items = $derived.by(() => this._items());
  totalCount = $derived.by(() => this.items.length);
  completedCount = $derived.by(
    () => this.items.filter((item) => item.status === 'completed').length,
  );
  failedCount = $derived.by(
    () => this.items.filter((item) => item.status === 'error').length,
  );
  totalBytes = $derived.by(() =>
    this.items.reduce((sum, item) => sum + item.file.size, 0),
  );
  overallProgress = $derived.by(() => {
    if (this.totalBytes === 0) {
      return 0;
    }

    const uploadedBytes = this.items.reduce(
      (sum, item) => sum + (item.progress / 100) * item.file.size,
      0,
    );

    return (uploadedBytes / this.totalBytes) * 100;
  });
  isCompleted = $derived.by(
    () => this.completedCount + this.failedCount === this.totalCount,
  );
  hasErrors = $derived.by(() => this.failedCount > 0);

  constructor(items: Getter<UploadItem[]>) {
    if (!items) throw new Error('Progress requires configuration.');
    this._items = items;
  }
}
