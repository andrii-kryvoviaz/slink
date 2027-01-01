import { choose } from '@slink/feature/Resource/copies';
import { traits } from '@slink/feature/Resource/traits';

import type { MediaItem } from '@slink/api/Response';

import type { ShareFormat } from '@slink/lib/settings';
import { localize } from '@slink/lib/utils/i18n';

export interface ShareFormatDescriptor {
  id: ShareFormat;
  label: string;
  short: string;
  icon: string;
}

export const shareFormats: {
  [Id in ShareFormat]: ShareFormatDescriptor & { id: Id };
} = {
  direct: {
    id: 'direct',
    get label() {
      return localize('Direct Link');
    },
    get short() {
      return localize('Link');
    },
    icon: 'ph:link',
  },
  markdown: {
    id: 'markdown',
    get label() {
      return localize('Markdown');
    },
    get short() {
      return /* @wc-ignore */ 'MD';
    },
    icon: 'ph:markdown-logo',
  },
  bbcode: {
    id: 'bbcode',
    get label() {
      return /* @wc-ignore */ 'BBCode';
    },
    get short() {
      return /* @wc-ignore */ 'BB';
    },
    icon: 'ph:brackets-square',
  },
  html: {
    id: 'html',
    get label() {
      return /* @wc-ignore */ 'HTML';
    },
    get short() {
      return /* @wc-ignore */ 'HTML';
    },
    icon: 'ph:code',
  },
  image: {
    id: 'image',
    get label() {
      return localize('Image Content');
    },
    get short() {
      return localize('Image');
    },
    icon: 'ph:image',
  },
};

export function offeredFormats(
  type: MediaItem['type'],
): ShareFormatDescriptor[] {
  const { copies } = traits[type];
  return Object.values(shareFormats).filter(({ id }) => copies[id]);
}

export function effectiveFormat(
  id: ShareFormat,
  type: MediaItem['type'],
): ShareFormat {
  return choose<never>(traits[type].copies, id).format;
}
