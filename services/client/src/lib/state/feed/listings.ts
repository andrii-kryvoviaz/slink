import type { ApiClientType } from '@slink/api/Client';
import type {
  BookmarkItem,
  BookmarkerItem,
  CollectionResponse,
  ImageItem,
  NotificationItem,
  ShareListItemResponse,
  UserListingItem,
} from '@slink/api/Response';
import { key } from '@slink/api/Response/Feed/FeedResponse';
import type { Tag } from '@slink/api/Response/Tag/TagResponse';

import { use } from '@slink/lib/state';
import { query } from '@slink/lib/state/TagFetchStrategy';
import { Bookmarks } from '@slink/lib/state/bookmarks.svelte';
import * as paging from '@slink/lib/state/core/feed/paging';
import { searchFilter } from '@slink/lib/state/core/url/search';
import { tagFilter } from '@slink/lib/state/core/url/tag';
import * as stores from '@slink/lib/state/entity';
import { adapters } from '@slink/lib/state/entity/image';
import { listing } from '@slink/lib/state/feed/listing';
import type { Scope } from '@slink/lib/state/feed/shares.svelte';
import type { Filter as TagFilter } from '@slink/lib/state/feed/tags.svelte';
import { stream, types } from '@slink/lib/state/public/stream';
import { Shares, adapter } from '@slink/lib/state/shares.svelte';

import {
  type NotificationFilterId,
  NotificationFilters,
} from '@slink/utils/notification';

const limits = { links: 100, bookmarkers: 12 } as const;
const timing = { inbox: 30 } as const;

export const history = listing({
  key: (image: ImageItem) => image.id,
  paging: paging.link,
  table: 'history',
  url: tagFilter,
  shared: {
    store: () => use(stores.Images).store,
    ...adapters.history,
  },
  load: ({ limit, cursor, next }, filter, api) => {
    if (next) return api.image.followMedia(next, limit);
    return api.image.getHistory({ limit, cursor, ...filter });
  },
});

export const explore = listing({
  key,
  paging: paging.link,
  url: searchFilter,
  shared: {
    store: () => use(stores.Images).store,
    ...adapters.explore,
    extensions: [stream],
  },
  load: ({ limit, cursor, next }, filter, api) => {
    if (next) return api.feed.followItems(next, limit);
    return api.feed.getItems('explore', {
      limit,
      cursor,
      type: types,
      ...filter,
    });
  },
});

export const bookmarks = listing({
  key: (bookmark: BookmarkItem) => bookmark.resource.id,
  paging: paging.link,
  shared: {
    store: () => use(stores.Images).store,
    ...adapters.bookmarks,
  },
  extensions: () => {
    const bookmarks = use(Bookmarks);
    return [(feed) => bookmarks.watch(feed.refresh)];
  },
  load: ({ limit, cursor, next }, _filter, api) => {
    if (next) return api.bookmark.followBookmarks(next, limit);
    return api.bookmark.getUserBookmarks(limit, cursor);
  },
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
  shared: { store: () => use(stores.Collections) },
  load: ({ limit, cursor }, search: string, api) =>
    api.collection.getList(limit, cursor, search),
});

export const collection = listing({
  key,
  paging: paging.link,
  size: (settings) => settings.collections.pageSize,
  shared: {
    store: () => use(stores.Images).store,
    ...adapters.collection,
  },
  load: ({ cursor, limit, next }, id: string, api) => {
    if (next) return api.feed.followItems(next, limit);
    return api.feed.getItems(id, { cursor, limit });
  },
});

export const shares = listing({
  key: (share: ShareListItemResponse) => share.shareId,
  paging: paging.cursor,
  table: 'shares',
  shared: { store: () => use(Shares).store, ...adapter },
  load: ({ limit, cursor }, scope: Scope, api) =>
    api.share.list({ limit, cursor, ...scope }),
});

export const links = listing({
  key: (share: ShareListItemResponse) => share.shareId,
  paging: paging.cursor,
  size: () => limits.links,
  shared: { store: () => use(Shares).store, ...adapter },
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
  shared: { store: () => use(stores.Tags) },
  load: ({ page, limit }, { search, mode, ...sorting }: TagFilter, api) =>
    api.tag.getList(
      query(mode, { page, limit, searchTerm: search, ...sorting }),
    ),
});

export const inbox = {
  key: (item: NotificationItem) => item.id,
  paging: paging.numbered,
  after: timing.inbox,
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
  shared: { store: () => use(stores.Users) },
  load: ({ page, limit }, _filter, api) => api.user.getUsers(page, { limit }),
});
