import { plural } from '#lib/utils/i18n/index.js';
import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';

import type { ImageListingItem } from '@slink/api/Response';

import type { Selection } from '@slink/lib/state/core/selection.svelte';
import type { Store } from '@slink/lib/state/entity';

export type BatchResult = {
  processed: string[];
  failed: Array<{ id: string; reason: string }>;
};

function countAssignments<T>(
  items: T[],
  getIds: (item: T) => string[],
): Map<string, number> {
  const map = new Map<string, number>();
  for (const item of items) {
    for (const id of getIds(item)) {
      map.set(id, (map.get(id) ?? 0) + 1);
    }
  }
  return map;
}

export class BatchContext {
  _isLoading: boolean = $state(false);

  private readonly _selectedItems = $derived.by(() => this._selection.items);

  readonly tagAssignmentCounts = $derived.by(() =>
    countAssignments(this._selectedItems, (item) =>
      (item.tags ?? []).map((t) => t.id),
    ),
  );

  readonly collectionAssignmentCounts = $derived.by(() =>
    countAssignments(
      this._selectedItems,
      (item) => item.collections?.map((c) => c.id) ?? [],
    ),
  );

  readonly selectedItemCount = $derived(this._selectedItems.length);

  get isLoading() {
    return this._isLoading;
  }
  get selectedIds() {
    return this._selection.keys;
  }
  get selectedItems() {
    return this._selectedItems;
  }
  get selection() {
    return this._selection;
  }

  constructor(
    private readonly _selection: Selection<ImageListingItem>,
    readonly images: Store<ImageListingItem>,
  ) {}

  async execute<T>(fn: () => Promise<T>): Promise<T | null> {
    this._isLoading = true;
    try {
      const [result] = await Promise.all([
        fn(),
        new Promise<void>((r) => setTimeout(r, 300)),
      ]);
      return result;
    } catch {
      return null;
    } finally {
      this._isLoading = false;
    }
  }

  notifyBatchResult(result: BatchResult): boolean {
    if (result.processed.length > 0) {
      toast.success(
        plural(result.processed.length, [
          'Successfully updated # image',
          'Successfully updated # images',
        ]),
      );
    }

    if (result.failed.length > 0) {
      toast.error(
        plural(result.failed.length, [
          'Failed to update # image',
          'Failed to update # images',
        ]),
      );
    }

    return result.processed.length > 0;
  }

  exitSelection() {
    this._selection.exit();
  }
}
