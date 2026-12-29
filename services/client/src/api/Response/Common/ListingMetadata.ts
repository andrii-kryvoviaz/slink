import { z } from 'zod';

export const metadata = z.object({
  size: z.number(),
  page: z.number(),
  total: z.number(),
  nextCursor: z.string().optional(),
  prevCursor: z.string().optional(),
  next: z.string().optional(),
});

const cursor = metadata.partial({ page: true });

export function page<T extends z.ZodType>(item: T) {
  return z.object({ data: z.array(item), meta: metadata });
}

export function feed<T extends z.ZodType>(item: T) {
  return z.object({ data: z.array(item), meta: cursor });
}

export type ListingMetadata = z.infer<typeof cursor>;
