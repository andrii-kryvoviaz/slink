import type { VideoItem } from '@slink/api/Response';

import { PreviewUrl } from '@slink/utils/url';

import type { Input } from './Player/Playback.svelte';

type State = VideoItem['media']['poster'];

interface Stage {
  waits: boolean;
  shown: boolean;
  linked: boolean;
}

export const stages: Record<State, Stage> = {
  none: { waits: false, shown: false, linked: false },
  pending: { waits: true, shown: false, linked: true },
  ready: { waits: false, shown: true, linked: true },
};

export interface Poster {
  id: string;
  src: string | null;
  state: State;
}

export interface Clip extends Input {
  readonly poster: Poster;
  readonly ratio: number;
}

type Source = Pick<VideoItem, 'id'> & {
  media: Pick<
    VideoItem['media'],
    'url' | 'width' | 'height' | 'duration' | 'poster'
  >;
};

export function clip({ id, media }: Source): Clip {
  return {
    src: media.url,
    poster: {
      id,
      src: PreviewUrl.poster(media.url, { width: 1600 }),
      state: media.poster,
    },
    duration: media.duration,
    ratio: media.width / media.height,
  };
}
