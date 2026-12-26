import { z } from 'zod';

import { media } from '@slink/api/Response/Resource/ResourceResponse';

export const details = media.extend({
  src: z.string(),
  supportsResize: z.boolean(),
  supportsFormatConversion: z.boolean(),
  isAnimated: z.boolean(),
});

export type ImageDetailsResponse = z.infer<typeof details>;
