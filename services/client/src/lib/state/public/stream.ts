import { ApiClient } from '@slink/api';

import type { FeedItem, ResourceItem } from '@slink/api/Response';
import { key } from '@slink/api/Response/Feed/FeedResponse';
import { change } from '@slink/api/Response/Image/Event';

import { ImageFeedEventType } from '@slink/lib/enum/ImageFeedEventType';
import {
  type Catchup,
  type Change,
  live,
} from '@slink/lib/state/core/feed/live.svelte';
import type { Query } from '@slink/lib/state/core/feed/paging';

import type { SearchFilter } from '@slink/utils/url';

import { read } from './window';

function list({ limit, cursor }: Pick<Query, 'limit' | 'cursor'>) {
  return ApiClient.feed.getItems('explore', {
    limit,
    cursor,
    type: ['image'],
  });
}

const changes = change.transform((message): Change<FeedItem, ResourceItem> => {
  if (message.event === ImageFeedEventType.Removed) {
    return { id: message.resource.id, remove: true };
  }
  const { resource } = message;
  if (resource.type !== 'image') return { id: resource.id };
  if (message.event === ImageFeedEventType.Added && message.item) {
    return {
      id: resource.id,
      value: resource,
      item: { ...message.item, resource },
    };
  }
  return { id: resource.id, value: resource };
});

const catchup: Catchup<FeedItem, SearchFilter, FeedItem> = async (
  feed,
  arrivals,
  { sync, signal },
) => {
  if (feed.filter.searchTerm) {
    arrivals.clear();
    return;
  }
  const rows = feed.items;
  const loaded = new Set(rows.map(key));
  const tail = feed.more ? rows.at(-1) : undefined;
  for (const [id, row] of arrivals) {
    if (loaded.has(id) || (tail && row.position < tail.position)) {
      arrivals.delete(id);
    }
  }
  if (!sync && !arrivals.size) return;
  const { settle, close } = feed.mark();
  try {
    const batch = {
      rows,
      arrivals: new Map(arrivals),
      size: feed.pages.size,
      more: feed.more,
      sync,
    };
    const snapshot = await read(batch, list, signal, (id) => loaded.has(id));
    if (!snapshot || signal.aborted) return;
    const { kind, data } = snapshot;
    let { meta } = snapshot;
    if (kind !== 'window') {
      const { nextCursor, next } = feed.pages;
      meta = { ...meta, nextCursor, next };
    }
    let carried: string[] = [];
    if (kind === 'prepend') carried = rows.map(key);
    feed.seed({ data, meta }, settle, carried);
    for (const [id, row] of batch.arrivals) {
      if (arrivals.get(id) === row) arrivals.delete(id);
    }
  } finally {
    close();
  }
};

export const stream = live<FeedItem, SearchFilter, ResourceItem, FeedItem>(
  'public-feed',
  changes,
  catchup,
);
