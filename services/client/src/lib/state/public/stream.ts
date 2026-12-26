import { ApiClient } from '@slink/api';

import type { FeedItem, ResourceItem } from '@slink/api/Response';
import { type Placement, key } from '@slink/api/Response/Feed/FeedResponse';
import { change } from '@slink/api/Response/Image/Event';

import { ResourceFeedEventType } from '@slink/lib/enum/ResourceFeedEventType';
import { topics } from '@slink/lib/services/mercure.service';
import {
  type Catchup,
  type Change,
  live,
} from '@slink/lib/state/core/feed/live.svelte';
import type { Query } from '@slink/lib/state/core/feed/paging';

import type { SearchFilter } from '@slink/utils/url';

import { older, read } from './window';

function list({ limit, cursor }: Pick<Query, 'limit' | 'cursor'>) {
  return ApiClient.feed.getItems('explore', { limit, cursor });
}

const changes = change.transform((message): Change<Placement, ResourceItem> => {
  if (message.event === ResourceFeedEventType.Removed) {
    return { id: message.resource.id };
  }
  const { resource } = message;
  if (message.event === ResourceFeedEventType.Added) {
    return { id: resource.id, value: resource, item: message.item };
  }
  return { id: resource.id, value: resource };
});

const catchup: Catchup<FeedItem, SearchFilter, Placement> = async (
  feed,
  arrivals,
  { sync, signal },
) => {
  if (feed.filter.searchTerm) {
    arrivals.clear();
    return;
  }
  const rows = feed.items;
  const loaded = new Map(rows.map((row) => [key(row), row]));
  const tail = feed.more ? rows.at(-1) : undefined;
  for (const [id, row] of arrivals) {
    const current = loaded.get(id);
    if ((current && !older(current, row)) || (tail && older(row, tail))) {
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

export const stream = live<FeedItem, SearchFilter, ResourceItem, Placement>(
  topics.explore,
  changes,
  catchup,
);
