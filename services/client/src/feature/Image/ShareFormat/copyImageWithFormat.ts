import { routes } from '#lib/utils/url/routes/index.js';

import type { MediaItem } from '@slink/api/Response';

import type { ShareFormat } from '@slink/lib/settings';

import { copyWithFormat } from './copyWithFormat';

export async function copyImageWithFormat(
  { id, media: { fileName } }: MediaItem,
  format: ShareFormat,
  resolveShare: (id: string) => Promise<string>,
): Promise<boolean> {
  const source = {
    content: () => routes.image.view(fileName, { absolute: true }),
    share: () => resolveShare(id),
  };

  return copyWithFormat(format, source, fileName);
}
