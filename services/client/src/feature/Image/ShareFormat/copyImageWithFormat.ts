import { routes } from '#lib/utils/url/routes/index.js';

import type { MediaItem } from '@slink/api/Response';

import type { ShareFormat } from '@slink/lib/settings';
import type { Shares } from '@slink/lib/state/shares.svelte';

import { copyWithFormat } from './copyWithFormat';

export async function copyImageWithFormat(
  item: MediaItem,
  format: ShareFormat,
  shares: Shares,
  resolveShare: (id: string) => Promise<string>,
): Promise<boolean> {
  const {
    id,
    media: { fileName },
  } = item;

  return copyWithFormat(item, format, shares, {
    alt: fileName,
    content: () => routes.image.view(fileName, { absolute: true }),
    share: () => resolveShare(id),
  });
}
