import { bytesToSize } from '#lib/utils/bytesConverter.js';

import type { ImageItem } from '@slink/api/Response';

import type { MediaTrait } from '../types';
import { copies } from './copies';

export const image: MediaTrait<ImageItem> = {
  icon: 'ph:image-duotone',
  copies,
  alt: ({ id }) => id,
  details: ({ media }) => [
    `${media.width}×${media.height}`,
    bytesToSize(media.size),
  ],
  hint: { icon: 'ph:arrows-out' },
  preload: ({ media }) => media.url,
};
