import { downloadByLink } from '#lib/utils/http/downloadByLink.js';
import { plural } from '#lib/utils/i18n/index.js';
import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
import { routes } from '#lib/utils/url/routes/index.js';

import type { Tag } from '@slink/api/Resources/TagResource';
import type { ImageListingItem } from '@slink/api/Response';
import type { CollectionResponse } from '@slink/api/Response';

import { use } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { duration, failure } from '@slink/lib/state/core/operation';
import type { Selection } from '@slink/lib/state/core/selection.svelte';
import { Images } from '@slink/lib/state/entity';
import { Draft } from '@slink/lib/state/selection';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { assignment } from './assignment';

const timing = { minimum: 300 } as const;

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

export class Batch {
  readonly images = use(Images);
  private readonly command = mutation(
    ({ request }: { request: () => Promise<BatchResult>; failure: string }) =>
      request(),
  ).pipe(
    duration({ min: timing.minimum }),
    failure((_cause, input) => {
      toast.error(input.failure);
    }),
  );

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

  get pending() {
    return this.command.pending;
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

  readonly changes;

  constructor(private readonly _selection: Selection<ImageListingItem>) {
    this.changes = {
      tags: new Draft<Tag>(
        () => ({
          counts: this.tagAssignmentCounts,
          total: this.selectedItemCount,
        }),
        (edits) =>
          this.reassign(
            (item) => ({ tags: assignment(item.tags, edits) }),
            'Failed to reassign tags. Please try again later.',
          ),
      ),
      collections: new Draft<CollectionResponse>(
        () => ({
          counts: this.collectionAssignmentCounts,
          total: this.selectedItemCount,
        }),
        ({ added, removed }) => {
          const edits = {
            added: added.map(({ id, name }) => ({ id, name })),
            removed,
          };
          return this.reassign(
            (item) => ({ collections: assignment(item.collections, edits) }),
            'Failed to reassign collections. Please try again later.',
          );
        },
      ),
    };
  }

  private async run(
    request: () => Promise<BatchResult>,
    failure: string,
    { rethrow = false } = {},
  ) {
    const version = this._selection.version;
    try {
      const result = await this.command({ request, failure });
      return { result, version };
    } catch (cause) {
      if (rethrow) throw cause;
      return;
    }
  }

  private settle({
    result,
    version,
  }: {
    result: BatchResult;
    version: number;
  }) {
    if (version !== this._selection.version) return;

    const failed = new Set(result.failed.map(({ id }) => id));
    const kept = this.selectedIds.filter((id) => failed.has(id));
    if (kept.length === 0) {
      this._selection.exit();
      return;
    }

    if (result.processed.length > 0) this._selection.all(kept);
  }

  private notify(result: BatchResult) {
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
  }

  private async reassign(
    patch: Parameters<Images['reassign']>[1],
    failure: string,
  ) {
    const rows = this.selectedItems.map(({ id, tags, collections }) => ({
      id,
      tags,
      collections,
    }));
    const completion = await this.run(
      () => this.images.reassign(rows, patch),
      failure,
      { rethrow: true },
    );
    if (!completion) return;
    const { result } = completion;
    this.notify(result);
    this.settle(completion);
    if (result.failed.length > 0) throw new Error(failure);
  }

  visibility = async (value: boolean) => {
    const ids = [...this.selectedIds];
    const completion = await this.run(
      () => this.images.visibility(ids, value),
      messages.image.failedToUpdateVisibility,
    );
    if (!completion) return;
    this.notify(completion.result);
    this.settle(completion);
  };

  download = () => {
    for (const {
      attributes: { fileName },
    } of this.selectedItems) {
      downloadByLink(routes.image.view(fileName, { absolute: true }), fileName);
    }
  };

  remove = async (preserve: boolean) => {
    const ids = [...this.selectedIds];
    const completion = await this.run(async () => {
      const { deleted, failed } = await this.images.deletion(ids, preserve);
      return { processed: deleted, failed };
    }, messages.image.failedToDeleteBatch);
    if (!completion) return;
    const { processed, failed } = completion.result;
    if (processed.length > 0) {
      toast.success(
        messages.image.deletedFromHistory(String(processed.length)),
      );
    }
    if (failed.length > 0) {
      toast.error(messages.image.failedToDeleteCount(String(failed.length)));
    }
    this.settle(completion);
  };
}
