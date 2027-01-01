import type { Fit } from '@slink/ui/components/picture';
import type { Snippet } from 'svelte';

import type { MediaItem, ResourceItem } from '@slink/api/Response';

import type { Copies } from './copies';

export type Media = { [Item in MediaItem as Item['type']]: Item };
export type Resources = { [Item in ResourceItem as Item['type']]: Item };

export interface TileProps<Item> {
  item: Item;
  src?: string;
  fit?: Fit;
  class?: string;
}

export interface SlideProps<Item> {
  item: Item;
  active: boolean;
}

export interface HeroProps<Item> {
  item: Item;
  frame: Snippet<[content: Snippet]>;
}

export interface Trait {
  icon: string;
}

export interface MediaTrait<Item> extends Trait {
  copies: Copies<Item>;
  alt(item: Item): string;
  details(item: Item): string[];
  hint: Trait | null;
  preload(item: Item): string | null;
}
