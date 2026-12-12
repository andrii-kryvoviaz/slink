import type { Tag } from '@slink/api/Resources/TagResource';
import type { CollectionResponse } from '@slink/api/Response';

import {
  type ImagePickerState,
  createCollectionPickerState,
  createImageTagPickerState,
} from '@slink/lib/state/ImagePickerState.svelte';
import {
  type PendingMultiSelection,
  createPendingMultiSelection,
} from '@slink/lib/state/PendingSelectionState.svelte';

import type { Batch } from './Batch.svelte';

interface BatchPickerDeps<TItem> {
  getCounts: () => Map<string, number>;
  getTotal: () => number;
  applyChanges: (
    selection: PendingMultiSelection,
    added: TItem[],
  ) => Promise<void>;
}

export class BatchPickerState<TItem extends { id: string }> {
  open = $state(false);
  creating = $state(false);
  readonly selection: PendingMultiSelection;

  constructor(
    readonly picker: ImagePickerState<TItem>,
    private readonly deps: BatchPickerDeps<TItem>,
  ) {
    this.selection = createPendingMultiSelection(() => ({
      counts: deps.getCounts(),
      total: deps.getTotal(),
    }));
  }

  change = (open: boolean) => {
    if (open) {
      this.selection.reset();
      this.resume();
    } else {
      this.open = false;
    }
  };

  create = () => {
    this.open = false;
    this.creating = true;
  };

  resume = () => {
    this.picker.load();
    this.open = true;
  };

  apply = async () => {
    if (!this.selection.hasChanges) return;
    await this.deps.applyChanges(
      this.selection,
      this.picker.resolve(this.selection.addedIds),
    );
    this.selection.reset();
  };
}

export const createBatchCollectionPickerState = (batchActions: Batch) => {
  return new BatchPickerState<CollectionResponse>(
    createCollectionPickerState(),
    {
      getCounts: () => batchActions.collectionAssignmentCounts,
      getTotal: () => batchActions.selectedItemCount,
      applyChanges: (s, added) => batchActions.reassignCollections(s, added),
    },
  );
};

export const createBatchTagPickerState = (batchActions: Batch) => {
  return new BatchPickerState<Tag>(createImageTagPickerState(), {
    getCounts: () => batchActions.tagAssignmentCounts,
    getTotal: () => batchActions.selectedItemCount,
    applyChanges: (s, added) => batchActions.reassignTags(s, added),
  });
};
