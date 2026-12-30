import { copyImageContent } from '@slink/feature/Image/ShareFormat/copyImageContent';

import type { ImageItem } from '@slink/api/Response';

import { type Copies, text } from '../copies';

export const copies: Copies<ImageItem> = {
  direct: text(({ link }) => link),
  markdown: text(({ link, alt }) => `![${alt}](${link})`),
  bbcode: text(({ link }) => `[img]${link}[/img]`),
  html: text(({ link, alt }) => `<img src="${link}" alt="${alt}" />`),
  image: ({ content }) => copyImageContent(content()),
};
