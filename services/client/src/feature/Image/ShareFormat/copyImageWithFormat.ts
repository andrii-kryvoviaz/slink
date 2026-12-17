import { routes } from '#lib/utils/url/routes/index.js';

import type { ShareFormat } from '@slink/lib/settings';

import { copyWithFormat } from './copyWithFormat';

export async function copyImageWithFormat(
  image: { id: string; fileName: string },
  format: ShareFormat,
  resolveShare: (id: string) => Promise<string>,
): Promise<boolean> {
  const source = {
    content: () => routes.image.view(image.fileName, { absolute: true }),
    share: () => resolveShare(image.id),
  };

  return copyWithFormat(format, source, image.fileName);
}
