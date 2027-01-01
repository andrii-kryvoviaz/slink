import { clip, stages } from '@slink/feature/Video/clip';

import { bytesToSize } from '#lib/utils/bytesConverter.js';

import type { VideoItem } from '@slink/api/Response';

import { formatDuration } from '@slink/utils/time/duration';

import type { MediaTrait } from '../types';
import { copies } from './copies';

type Measured = {
  media: Pick<VideoItem['media'], 'width' | 'height' | 'duration' | 'size'>;
};

export const video = {
  icon: 'ph:video-duotone',
  copies,
  alt: ({ media }) => media.fileName,
  details: ({ media }: Measured) => [
    `${media.width}×${media.height}`,
    formatDuration(media.duration),
    bytesToSize(media.size),
  ],
  hint: null,
  preload: (item) => {
    const { src, state } = clip(item).poster;
    if (!stages[state].shown) return null;
    return src;
  },
} satisfies MediaTrait<VideoItem>;
