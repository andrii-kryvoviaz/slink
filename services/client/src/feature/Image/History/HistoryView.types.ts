import type { ImageItem } from '@slink/api/Response';

import type { Selection } from '@slink/lib/state/core/selection.svelte';

export interface HistoryViewProps {
  items?: ImageItem[];
  selection?: Selection<ImageItem>;
}
