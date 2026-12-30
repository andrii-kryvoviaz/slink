import { type Source, choose } from '@slink/feature/Resource/copies';
import { trait } from '@slink/feature/Resource/traits';

import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';

import type { MediaItem } from '@slink/api/Response';

import type { ShareFormat } from '@slink/lib/settings';
import type { Shares } from '@slink/lib/state/shares.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

async function locked(id: string, shares: Shares): Promise<boolean> {
  try {
    const { requiresPassword } = await shares.issue({ type: 'media', id });
    return requiresPassword;
  } catch (error) {
    if (shares.active) toast.error(messages.general.somethingWentWrong);
    throw error;
  }
}

export async function copyWithFormat(
  item: MediaItem,
  format: ShareFormat,
  shares: Shares,
  source: Source,
): Promise<boolean> {
  const { copy } = choose(trait(item).copies, format);

  try {
    if (
      await copy({ ...source, item, locked: () => locked(item.id, shares) })
    ) {
      return true;
    }

    toast.error(messages.general.somethingWentWrong);
    return false;
  } catch {
    return false;
  }
}
