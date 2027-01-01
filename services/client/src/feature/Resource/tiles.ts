import type { Component } from 'svelte';

import CollectionTile from './Collection/Tile.svelte';
import ImageTile from './Image/Tile.svelte';
import VideoTile from './Video/Tile.svelte';
import type { Resources, TileProps } from './types';

type Tile<Item> = Component<TileProps<Item>>;

const tiles: { [Type in keyof Resources]: Tile<Resources[Type]> } = {
  image: ImageTile,
  video: VideoTile,
  collection: CollectionTile,
};

export function tile<Type extends keyof Resources>(
  item: Resources[Type] & { type: Type },
): Tile<Resources[Type]> {
  return tiles[item.type];
}
