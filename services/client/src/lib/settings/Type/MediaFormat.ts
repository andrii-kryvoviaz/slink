import { z } from 'zod';

export const format = z.object({
  value: z.string(),
  label: z.string(),
  bit: z.number(),
});

export type MediaFormatOption = z.infer<typeof format>;
