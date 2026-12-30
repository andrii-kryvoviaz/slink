import { clip, stages } from '@slink/feature/Video/clip';

import { bytesToSize } from '#lib/utils/bytesConverter.js';

import type { VideoItem } from '@slink/api/Response';

import { formatDuration } from '@slink/utils/time/duration';

import type { MediaTrait } from '../types';

export const video: MediaTrait<VideoItem> = {
  icon: 'ph:video-duotone',
  details: ({ media }) => [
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
};
