import type { BatchContext } from '@slink/feature/Image/History/BatchContext.svelte';

import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';

import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

export async function updateVisibility(
  ctx: BatchContext,
  isPublic: boolean,
): Promise<void> {
  const selectedIds = ctx.selectedIds;
  const result = await ctx.execute(() =>
    ctx.images.visibility(selectedIds, isPublic),
  );
  if (!ctx.images.active) return;
  if (!result) {
    toast.error(messages.image.failedToUpdateVisibility);
    return;
  }
  if (!ctx.notifyBatchResult(result)) return;
  ctx.exitSelection();
}
