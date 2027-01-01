import type { Snippet } from 'svelte';

import type {
  CollectionItem,
  MediaItem,
  ResourceItem,
  UnavailableItem,
} from '@slink/api/Response';
import { isResource } from '@slink/api/Response/Resource/ResourceResponse';

export type ExploreViewItem = ResourceItem | UnavailableItem;

export const isCollection = (item: ExploreViewItem): item is CollectionItem =>
  isResource(item) && item.type === 'collection';

export interface ExploreViewProps {
  items?: ExploreViewItem[];
  licensingEnabled: boolean;
  userIsAdmin: boolean;
  badge?: Snippet<[MediaItem]>;
  unavailable?: Snippet<[Pick<ResourceItem, 'id'>]>;
}
