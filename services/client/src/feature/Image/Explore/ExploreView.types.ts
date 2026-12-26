import type { Snippet } from 'svelte';

import type {
  ImageItem,
  ResourceItem,
  UnavailableItem,
} from '@slink/api/Response';
import { isResource } from '@slink/api/Response/Resource/ResourceResponse';

export type ExploreViewItem = ResourceItem | UnavailableItem;

export const hasMedia = (item: ExploreViewItem): item is ImageItem =>
  isResource(item) && item.type === 'image';

export interface ExploreViewProps {
  items?: ExploreViewItem[];
  licensingEnabled: boolean;
  userIsAdmin: boolean;
  badge?: Snippet<[ImageItem]>;
  unavailable?: Snippet<[Pick<ResourceItem, 'id'>]>;
}
