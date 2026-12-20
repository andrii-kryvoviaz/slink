import type {
  BookmarkItem,
  CollectionItem,
  ImageListingItem,
  PublicImage,
} from '@slink/api/Response';

import type { Projection } from './binding';

type Shapes = {
  explore: PublicImage;
  bookmarks: BookmarkItem;
  collection: CollectionItem;
};

export const adapters: {
  [Key in keyof Shapes]: Projection<Shapes[Key], ImageListingItem>;
} = {
  explore: {
    read: (image) => ({ kind: 'full', value: image }),
    write: (image, row) => ({ ...image, position: row.position }),
    keep: (image) => image.attributes?.isPublic !== false,
  },
  bookmarks: {
    read: ({ image }) => {
      if ('url' in image) return { kind: 'full', value: image };
      return { kind: 'partial', value: { isBookmarked: true } };
    },
    write: (image, row) => ({ ...row, image }),
    keep: (image) => image.isBookmarked !== false,
  },
  collection: {
    read: ({ item }) => {
      if (item && 'attributes' in item && item.url)
        return { kind: 'full', value: item };
    },
    write: (item, row) => ({ ...row, item }),
  },
};
