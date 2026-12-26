import type { MediaItem } from '@slink/api/Response';

import type { Selection } from '@slink/lib/state/core/selection.svelte';

export interface HistoryViewProps {
  items?: MediaItem[];
  selection?: Selection<MediaItem>;
}
