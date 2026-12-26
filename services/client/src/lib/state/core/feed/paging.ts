import { type Read, all } from '@slink/lib/state/core/resource.svelte';

export type Metadata = {
  page?: number;
  size: number;
  total: number;
  nextCursor?: string | null;
  prevCursor?: string | null;
  next?: string | null;
};

export type Query = {
  page: number;
  limit: number;
  cursor?: string;
  next?: string;
};

export type Chunk = {
  query: Query;
  meta: Metadata;
  ids: string[];
};

export const limits = { page: 12, notifications: 50 } as const;

type Gap = {
  shown: readonly Read<Chunk>[];
  missing: number;
  more: boolean;
  grow(limit: number): unknown;
};

export interface Paging {
  query(number: number, before: Chunk | undefined, size: number): Query;
  more(last: Chunk | undefined, size: number): boolean;
  fill(gap: Gap): unknown;
}

export const cursor: Paging = {
  query: (number, before, size) => ({
    page: number,
    limit: size,
    cursor: before?.meta.nextCursor ?? undefined,
  }),
  more: (last) => Boolean(last?.meta.nextCursor),
  fill: ({ shown, missing, more, grow }) => {
    if (shown.length > 1 && more) return grow(missing);
    return shown.at(-1)?.run();
  },
};

export const link: Paging = {
  query: (number, before, size) => ({
    page: number,
    limit: size,
    cursor: before?.meta.nextCursor ?? undefined,
    next: before?.meta.next ?? undefined,
  }),
  more: (last) => Boolean(last?.meta.next),
  fill: cursor.fill,
};

export const numbered: Paging = {
  query: (number, _before, size) => ({ page: number, limit: size }),
  more: (last, size) =>
    Boolean(last && last.query.page * size < last.meta.total),
  fill: ({ shown }) => all(shown).run(),
};
