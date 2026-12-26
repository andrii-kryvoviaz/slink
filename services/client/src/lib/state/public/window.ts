import type { FeedItem } from '@slink/api/Response';
import { type Placement, key } from '@slink/api/Response/Feed/FeedResponse';

import type { Listing } from '@slink/lib/state/core/feed/Feed.svelte';
import type { Query } from '@slink/lib/state/core/feed/paging';

export type Batch = Readonly<{
  rows: readonly FeedItem[];
  arrivals: ReadonlyMap<string, Placement>;
  size: number;
  sync: boolean;
  more: boolean;
}>;

export type Snapshot = Listing<FeedItem> & {
  kind: 'prepend' | 'window' | 'trimmed';
};

const limits = { catchup: 96 } as const;

export function older(row: Placement, than: Placement) {
  if (row.position !== than.position) return row.position < than.position;
  return row.id < than.id;
}

export async function read(
  { rows, arrivals, size, sync, more }: Batch,
  list: (query: Pick<Query, 'limit' | 'cursor'>) => Promise<Listing<FeedItem>>,
  signal: AbortSignal,
  has: (id: string) => boolean,
): Promise<Snapshot | undefined> {
  const loaded = rows.length;
  const limit =
    sync || !loaded
      ? Math.max(loaded + arrivals.size, size)
      : arrivals.size + 1;
  const head = await list({ limit });
  if (signal.aborted) return;

  const added = !sync && prefix(head.data, rows, arrivals);
  if (added) return { data: added, meta: head.meta, kind: 'prepend' };

  const tail = rows.at(-1);
  const data = [...head.data];
  let { meta } = head;
  let next = sync ? size : extension(loaded, data, arrivals, has);
  const maximum = loaded + limits.catchup;
  while (meta.nextCursor && data.length < maximum && !signal.aborted) {
    if (covered(tail, data.at(-1), more)) break;
    const page = await list({
      cursor: meta.nextCursor,
      limit: Math.min(next, maximum - data.length),
    });
    meta = page.meta;
    if (!page.data.length) break;
    data.push(...page.data);
    next *= 2;
  }

  const end = more ? edge(data, tail, loaded) : undefined;
  if (end) return { data: data.slice(0, end), meta, kind: 'trimmed' };
  return { data, meta, kind: 'window' };
}

function prefix(
  head: FeedItem[],
  rows: readonly FeedItem[],
  arrivals: ReadonlyMap<string, Placement>,
) {
  const first = rows.find((row) => !arrivals.has(key(row)));
  const last = head[arrivals.size];
  if (!first || !last || key(last) !== key(first)) return;
  const added = head.slice(0, arrivals.size);
  if (added.every((row) => arrivals.has(key(row)))) return added;
}

function covered(
  tail: FeedItem | undefined,
  last: FeedItem | undefined,
  more: boolean,
) {
  return !tail || !last || (more && !older(tail, last));
}

function edge(rows: FeedItem[], tail: FeedItem | undefined, loaded: number) {
  if (!tail) return;
  const end = rows.findLastIndex((row) => !older(row, tail)) + 1;
  if (end >= loaded && end < rows.length) return end;
}

function extension(
  loaded: number,
  head: FeedItem[],
  arrivals: ReadonlyMap<string, Placement>,
  has: (id: string) => boolean,
) {
  const added = new Set(arrivals.keys());
  for (const row of head) if (!has(key(row))) added.add(key(row));
  return Math.max(1, loaded + added.size - head.length);
}
