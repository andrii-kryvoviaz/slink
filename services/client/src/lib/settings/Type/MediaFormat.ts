import { z } from 'zod';

import { mediaTypes } from '@slink/api/Response/Resource/ResourceResponse';

export const format = z.object({
  value: z.string(),
  label: z.string(),
});

export const known = format.extend({
  type: z.enum(mediaTypes),
  extensions: z.array(z.string()),
  mimeTypes: z.array(z.string()),
  target: z
    .object({
      label: z.string(),
      lossy: z.boolean(),
      animated: z.boolean(),
    })
    .nullable(),
});

export type MediaFormatOption = z.infer<typeof format>;
export type Format = z.infer<typeof known>;

export const selection = z.codec(z.string(), z.array(z.string()), {
  decode: (text) => text.split(','),
  encode: (names) => names.join(','),
});
