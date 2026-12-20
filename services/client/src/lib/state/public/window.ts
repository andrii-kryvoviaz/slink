import type { PublicImage } from '@slink/api/Response';

import type { Listing } from '@slink/lib/state/core/feed/Feed.svelte';
import type { Query } from '@slink/lib/state/core/feed/paging';

export type Batch = Readonly<{
  rows: readonly PublicImage[];
  arrivals: ReadonlyMap<string, PublicImage>;
  size: number;
  sync: boolean;
  more: boolean;
}>;

export type Snapshot = Listing<PublicImage> & {
  kind: 'prepend' | 'window' | 'trimmed';
};

const limits = { catchup: 96 } as const;

export async function read(
  { rows, arrivals, size, sync, more }: Batch,
  list: (
    query: Pick<Query, 'limit' | 'cursor'>,
  ) => Promise<Listing<PublicImage>>,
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

  const added = !sync && prefix(head.data, rows[0], arrivals);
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
  head: PublicImage[],
  first: PublicImage | undefined,
  arrivals: ReadonlyMap<string, PublicImage>,
) {
  if (!first || head[arrivals.size]?.id !== first.id) return;
  const added = head.slice(0, arrivals.size);
  if (added.every((image) => arrivals.has(image.id))) return added;
}

function covered(
  tail: PublicImage | undefined,
  last: PublicImage | undefined,
  more: boolean,
) {
  return !tail || !last || (more && last.position <= tail.position);
}

function edge(
  rows: PublicImage[],
  tail: PublicImage | undefined,
  loaded: number,
) {
  const end = rows.findIndex((image) => image.id === tail?.id) + 1;
  if (end >= loaded && end < rows.length) return end;
}

function extension(
  loaded: number,
  head: PublicImage[],
  arrivals: ReadonlyMap<string, PublicImage>,
  has: (id: string) => boolean,
) {
  const added = new Set(arrivals.keys());
  for (const image of head) if (!has(image.id)) added.add(image.id);
  return Math.max(1, loaded + added.size - head.length);
}
