import { Resource } from '@slink/lib/state/core/resource.svelte';

export type Metadata = {
  page?: number;
  size: number;
  total: number;
  nextCursor?: string | null;
  prevCursor?: string | null;
};

export type Query = {
  page: number;
  limit: number;
  cursor?: string;
};

export type Chunk = {
  query: Query;
  meta: Metadata;
  ids: string[];
};

export const limits = { page: 12, notifications: 50 } as const;

export interface Paging {
  query(number: number, before: Chunk | undefined, size: number): Query;
  more(last: Chunk | undefined, size: number): boolean;
  fill(shown: readonly Resource<Chunk>[]): void;
}

export const cursor: Paging = {
  query: (number, before, size) => ({
    page: number,
    limit: size,
    cursor: before?.meta.nextCursor ?? undefined,
  }),
  more: (last) => Boolean(last?.meta.nextCursor),
  fill: (shown) => {
    const last = shown.at(-1);
    if (last?.value !== undefined) void last.run();
  },
};

export const numbered: Paging = {
  query: (number, _before, size) => ({ page: number, limit: size }),
  more: (last, size) =>
    Boolean(last && last.query.page * size < last.meta.total),
  fill: (shown) => void Resource.all(shown).run(),
};
