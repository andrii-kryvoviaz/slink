import type {
  BookmarkItem,
  FeedItem,
  ImageItem,
  ResourceItem,
} from '@slink/api/Response';
import { isResource } from '@slink/api/Response/Resource/ResourceResponse';

import type { Projection } from './binding';

type Shapes = {
  explore: FeedItem;
  bookmarks: BookmarkItem;
  collection: FeedItem;
  history: ImageItem;
};

const placed: Projection<FeedItem, ResourceItem> = {
  read: ({ resource }) => {
    if (resource) return { kind: 'full', value: resource };
  },
  write: (resource, row) => {
    if (row.resource) return { ...row, resource };
    return row;
  },
};

export const adapters: {
  [Key in keyof Shapes]: Projection<Shapes[Key], ResourceItem>;
} = {
  explore: {
    ...placed,
    keep: (resource) => resource.isPublic !== false,
  },
  bookmarks: {
    read: ({ resource }) => {
      if (isResource(resource)) return { kind: 'full', value: resource };
      return { kind: 'partial', value: { isBookmarked: true } };
    },
    write: (resource, row) => ({ ...row, resource }),
    keep: (resource) => resource.isBookmarked !== false,
  },
  collection: placed,
  history: {
    read: (image) => ({ kind: 'full', value: image }),
    write: (resource, row) => {
      if (resource.type === 'image') return resource;
      return row;
    },
  },
};
