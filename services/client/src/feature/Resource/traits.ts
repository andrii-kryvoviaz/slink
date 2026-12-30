import type { MediaItem } from '@slink/api/Response';

import { collection } from './Collection/traits';
import { image } from './Image/traits';
import { video } from './Video/traits';
import type { MediaTrait, Resources, Trait } from './types';

type Traits<Item> = [Item] extends [MediaItem] ? MediaTrait<Item> : Trait;

export const traits: { [Type in keyof Resources]: Traits<Resources[Type]> } = {
  image,
  video,
  collection,
};

export function trait<Type extends keyof Resources>(
  item: Resources[Type] & { type: Type },
): Traits<Resources[Type]> {
  return traits[item.type];
}
