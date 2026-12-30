import type { Fit } from '@slink/ui/components/picture';
import type { Snippet } from 'svelte';

import type { HTMLImgAttributes } from 'svelte/elements';

import type { ResourceItem } from '@slink/api/Response';

export type Resources = { [Item in ResourceItem as Item['type']]: Item };

export interface TileProps<Item> {
  item: Item;
  src?: string;
  fit?: Fit;
  class?: string;
  fetchpriority?: HTMLImgAttributes['fetchpriority'];
  children?: Snippet;
}

export interface Trait {
  icon: string;
}

export interface MediaTrait<Item> extends Trait {
  details(item: Item): string[];
  hint: Trait | null;
}
