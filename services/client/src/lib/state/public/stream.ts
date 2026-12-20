import { ApiClient } from '@slink/api';

import type { ImageListingItem, PublicImage } from '@slink/api/Response';
import { change } from '@slink/api/Response/Image/Event';

import { ImageFeedEventType } from '@slink/lib/enum/ImageFeedEventType';
import type { Listing } from '@slink/lib/state/core/feed/Feed.svelte';
import {
  type Catchup,
  type Change,
  live,
} from '@slink/lib/state/core/feed/live.svelte';
import type { Query } from '@slink/lib/state/core/feed/paging';

import type { SearchFilter } from '@slink/utils/url';

import { type Snapshot, read } from './window';

function list({ limit, cursor }: Pick<Query, 'limit' | 'cursor'>) {
  return ApiClient.image.getPublicImages({ limit, cursor });
}

const changes = change.transform((message): Change<PublicImage> => {
  if (message.event === ImageFeedEventType.Removed) {
    return { id: message.imageId };
  }
  return { id: message.image.id, item: message.image };
});

type Head = (
  snapshot: Snapshot,
  rows: readonly PublicImage[],
  cursor: string | null | undefined,
) => Listing<PublicImage>;

const heads = {
  prepend: ({ data, meta }, _rows, cursor) => ({
    data,
    meta: { ...meta, nextCursor: cursor },
  }),
  trimmed: ({ data, meta }, _rows, cursor) => ({
    data,
    meta: { ...meta, nextCursor: cursor },
  }),
  window: ({ data, meta }) => ({ data, meta }),
} satisfies Record<Snapshot['kind'], Head>;

const catchup: Catchup<PublicImage, SearchFilter, PublicImage> = async (
  feed,
  arrivals,
  { sync, signal },
) => {
  if (feed.filter.searchTerm) {
    arrivals.clear();
    return;
  }
  const rows = feed.items;
  const loaded = new Set(rows.map((image) => image.id));
  const tail = feed.more ? rows.at(-1) : undefined;
  for (const [id, image] of arrivals) {
    if (loaded.has(id) || (tail && image.position < tail.position)) {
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
    const head = heads[snapshot.kind](snapshot, rows, feed.pages.nextCursor);
    let carried: string[] = [];
    if (snapshot.kind === 'prepend') carried = rows.map(({ id }) => id);
    feed.seed(head, settle, carried);
    for (const [id, image] of batch.arrivals) {
      if (arrivals.get(id) === image) arrivals.delete(id);
    }
  } finally {
    close();
  }
};

export const stream = live<
  PublicImage,
  SearchFilter,
  ImageListingItem,
  PublicImage
>('public-feed', changes, catchup);
