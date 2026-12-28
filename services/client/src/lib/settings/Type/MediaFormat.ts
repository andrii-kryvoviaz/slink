import { z } from 'zod';

export const format = z.object({
  value: z.string(),
  label: z.string(),
});

export type MediaFormatOption = z.infer<typeof format>;
