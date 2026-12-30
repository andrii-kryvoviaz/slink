import type { VideoItem } from '@slink/api/Response';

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
