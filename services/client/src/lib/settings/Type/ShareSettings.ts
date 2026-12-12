import { z } from 'zod';

export const share = z.object({
  enableUrlShortening: z.boolean(),
  shortUrlLength: z.number(),
});

export type ShareSettings = z.infer<typeof share>;
