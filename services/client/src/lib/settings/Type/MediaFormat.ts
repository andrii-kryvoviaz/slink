import { z } from 'zod';

export const format = z.object({
  value: z.string(),
  label: z.string(),
});

export type MediaFormatOption = z.infer<typeof format>;

export const selection = z.codec(z.string(), z.array(z.string()), {
  decode: (text) => text.split(','),
  encode: (names) => names.join(','),
});
