import { downloadByLink } from '#lib/utils/http/downloadByLink.js';
import { plural } from '#lib/utils/i18n/index.js';
import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
import { routes } from '#lib/utils/url/routes/index.js';

import type { Tag } from '@slink/api/Resources/TagResource';
import type { CollectionItem, MediaItem } from '@slink/api/Response';
import type { BatchResult } from '@slink/api/Response/Common/Batch';

import { use } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { duration, failure } from '@slink/lib/state/core/operation';
import type { Selection } from '@slink/lib/state/core/selection.svelte';
import { Library } from '@slink/lib/state/entity';
import { Draft } from '@slink/lib/state/selection';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

const timing = { minimum: 300 } as const;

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
  private readonly library = use(Library);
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

  constructor(private readonly _selection: Selection<MediaItem>) {
    this.changes = {
      tags: new Draft<Tag>(
        () => ({
          counts: this.tagAssignmentCounts,
          total: this.selectedItemCount,
        }),
        (edits) =>
          this.reassign(
            (rows) => this.library.tags(rows, edits),
            'Failed to reassign tags. Please try again later.',
          ),
      ),
      collections: new Draft<CollectionItem>(
        () => ({
          counts: this.collectionAssignmentCounts,
          total: this.selectedItemCount,
        }),
        ({ added, removed }) => {
          const edits = {
            added: added.map(({ id, collection }) => ({
              id,
              name: collection.name,
            })),
            removed,
          };
          return this.reassign(
            (rows) => this.library.collections(rows, edits),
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
          'Successfully updated # item',
          'Successfully updated # items',
        ]),
      );
    }

    if (result.failed.length > 0) {
      toast.error(
        plural(result.failed.length, [
          'Failed to update # item',
          'Failed to update # items',
        ]),
      );
    }
  }

  private async reassign(
    request: (rows: MediaItem[]) => Promise<BatchResult>,
    failure: string,
  ) {
    const rows = this.selectedItems;
    const completion = await this.run(() => request(rows), failure, {
      rethrow: true,
    });
    if (!completion) return;
    const { result } = completion;
    this.notify(result);
    this.settle(completion);
    if (result.failed.length > 0) throw new Error(failure);
  }

  visibility = async (value: boolean) => {
    const ids = [...this.selectedIds];
    const completion = await this.run(
      () => this.library.visibility(ids, value),
      messages.media.failedToUpdateVisibility,
    );
    if (!completion) return;
    this.notify(completion.result);
    this.settle(completion);
  };

  download = () => {
    for (const {
      media: { fileName },
    } of this.selectedItems) {
      downloadByLink(routes.media.view(fileName, { absolute: true }), fileName);
    }
  };

  remove = async (preserve: boolean) => {
    const ids = [...this.selectedIds];
    const completion = await this.run(
      () => this.library.deletion(ids, preserve),
      messages.media.failedToDelete,
    );
    if (!completion) return;
    const { processed, failed } = completion.result;
    if (processed.length > 0) {
      toast.success(
        messages.media.deletedFromHistory(String(processed.length)),
      );
    }
    if (failed.length > 0) {
      toast.error(messages.media.failedToDeleteCount(String(failed.length)));
    }
    this.settle(completion);
  };
}
