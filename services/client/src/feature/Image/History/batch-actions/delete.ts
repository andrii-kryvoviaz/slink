import type { BatchContext } from '@slink/feature/Image/History/BatchContext.svelte';

import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';

import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

export async function batchDelete(
  ctx: BatchContext,
  preserveOnDisk: boolean,
): Promise<void> {
  const selectedIds = ctx.selectedIds;
  const result = await ctx.execute(() =>
    ctx.images.deletion(selectedIds, preserveOnDisk),
  );

  if (!ctx.images.active) return;
  if (!result) {
    toast.error(messages.image.failedToDeleteBatch);
    return;
  }

  if (result.deleted.length > 0) {
    toast.success(
      messages.image.deletedFromHistory(String(result.deleted.length)),
    );
  }

  if (result.failed.length > 0) {
    toast.error(
      messages.image.failedToDeleteCount(String(result.failed.length)),
    );
  }

  ctx.exitSelection();
}
