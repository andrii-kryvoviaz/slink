import type { ImageListingItem } from '@slink/api/Response';

import type { Selection } from '@slink/lib/state/core/selection.svelte';

export interface HistoryViewProps {
  items?: ImageListingItem[];
  selection?: Selection<ImageListingItem>;
}
