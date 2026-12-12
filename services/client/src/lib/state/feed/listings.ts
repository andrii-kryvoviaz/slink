import type { ApiClientType } from '@slink/api/Client';
import type {
  BookmarkItem,
  BookmarkerItem,
  CollectionItem,
  CollectionResponse,
  ImageListingItem,
  NotificationItem,
  PublicImage,
  ShareListItemResponse,
  UserListingItem,
} from '@slink/api/Response';
import type { Tag } from '@slink/api/Response/Tag/TagResponse';

import { query } from '@slink/lib/state/TagFetchStrategy';
import * as paging from '@slink/lib/state/core/feed/paging';
import { searchFilter } from '@slink/lib/state/core/url/search';
import { tagFilter } from '@slink/lib/state/core/url/tag';
import * as stores from '@slink/lib/state/entity';
import { listing } from '@slink/lib/state/feed/listing';
import type { Scope } from '@slink/lib/state/feed/shares.svelte';
import type { Filter as TagFilter } from '@slink/lib/state/feed/tags.svelte';
import { stream } from '@slink/lib/state/public/stream';

import {
  type NotificationFilterId,
  NotificationFilters,
} from '@slink/utils/notification';
import type { DeepPartial } from '@slink/utils/object/deepMerge';

const limits = { links: 100, bookmarkers: 12 } as const;

export const history = listing({
  key: (image: ImageListingItem) => image.id,
  paging: paging.cursor,
  table: 'history',
  url: tagFilter,
  shared: { store: stores.images },
  load: ({ limit, cursor }, filter, api) =>
    api.image.getHistory({ limit, cursor, ...filter }),
});

export const explore = listing({
  key: (image: PublicImage) => image.id,
  paging: paging.cursor,
  url: searchFilter,
  shared: {
    store: stores.images,
    entity: (image) => {
      if (image.attributes?.isPublic === false) return undefined;
      return image;
    },
    extensions: [stream],
  },
  load: ({ limit, cursor }, filter, api) =>
    api.image.getPublicImages({ limit, cursor, ...filter }),
});

export const bookmarks = listing({
  key: (bookmark: BookmarkItem) => bookmark.image.id,
  paging: paging.cursor,
  shared: {
    store: stores.images,
    entity: (image) => {
      if (image.isBookmarked === false) return undefined;
      return { image };
    },
  },
  load: ({ limit, cursor }, _filter, api) =>
    api.bookmark.getUserBookmarks(limit, cursor),
});

export const bookmarkers = listing({
  key: (bookmarker: BookmarkerItem) => bookmarker.id,
  paging: paging.cursor,
  size: () => limits.bookmarkers,
  load: ({ limit, cursor }, image: string, api) =>
    api.bookmark.getImageBookmarkers(image, limit, cursor),
});

export const collections = listing({
  key: (collection: CollectionResponse) => collection.id,
  paging: paging.cursor,
  table: 'collections',
  shared: { store: stores.collections },
  load: ({ limit, cursor }, search: string, api) =>
    api.collection.getList(limit, cursor, search),
});

export const collection = listing({
  key: (row: CollectionItem) => row.itemId,
  paging: paging.cursor,
  size: (settings) => settings.collections.pageSize,
  shared: {
    store: stores.images,
    entity: (image): DeepPartial<CollectionItem> => ({ item: image }),
  },
  load: ({ cursor, limit }, id: string, api) =>
    api.collection.getItems(id, cursor, limit),
});

export const shares = listing({
  key: (share: ShareListItemResponse) => share.shareId,
  paging: paging.cursor,
  table: 'shares',
  load: ({ limit, cursor }, scope: Scope, api) =>
    api.share.list({ limit, cursor, ...scope }),
});

export const links = listing({
  key: (share: ShareListItemResponse) => share.shareId,
  paging: paging.cursor,
  size: () => limits.links,
  load: ({ limit, cursor }, image: string, api) =>
    api.share.list({
      limit,
      cursor,
      shareableId: image,
      shareableType: 'image',
    }),
});

export const tags = listing({
  key: (tag: Tag) => tag.id,
  paging: paging.numbered,
  table: 'tags',
  shared: { store: stores.tags },
  load: ({ page, limit }, { search, mode, ...sorting }: TagFilter, api) =>
    api.tag.getList(
      query(mode, { page, limit, searchTerm: search, ...sorting }),
    ),
});

export const inbox = {
  key: (item: NotificationItem) => item.id,
  paging: paging.numbered,
  load: (
    { page, limit }: paging.Query,
    filter: NotificationFilterId,
    api: ApiClientType,
  ) =>
    api.notification.getNotifications(
      page,
      limit,
      NotificationFilters.queryOf(filter),
    ),
};

export const notifications = listing({
  ...inbox,
  size: () => paging.limits.notifications,
});

export const users = listing({
  key: (user: UserListingItem) => user.id,
  paging: paging.numbered,
  table: 'users',
  shared: { store: stores.users },
  load: ({ page, limit }, _filter, api) => api.user.getUsers(page, { limit }),
});
