import { copyText } from '#lib/utils/ui/clipboard.js';

import type { ShareFormat } from '@slink/lib/settings';

export interface Source {
  alt: string;
  content: () => string;
  share: () => Promise<string> | string;
}

export interface Subject<Item> extends Source {
  item: Item;
  locked: () => Promise<boolean>;
}

export interface Linked<Item> extends Subject<Item> {
  link: string;
}

type Copy<Item> = (subject: Subject<Item>) => Promise<boolean>;

export type Copies<Item> = Partial<Record<ShareFormat, Copy<Item>>> & {
  direct: Copy<Item>;
};

export function text<Item>(
  write: (linked: Linked<Item>) => Promise<string> | string,
): Copy<Item> {
  return async (subject) => {
    const link = await subject.share();
    return copyText(await write({ ...subject, link }));
  };
}

export function choose<Item>(copies: Copies<Item>, format: ShareFormat) {
  const copy = copies[format];
  if (copy) return { format, copy };

  return { format: 'direct' as const, copy: copies.direct };
}
