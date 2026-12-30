import { z } from 'zod';

import { image, video } from '@slink/api/Response/Resource/ResourceResponse';

const detail = {
  src: z.string(),
  supportsResize: z.boolean(),
  supportsFormatConversion: z.boolean(),
  isAnimated: z.boolean(),
};

export const details = z.discriminatedUnion('type', [
  image.extend(detail),
  video.extend(detail),
]);

export type ImageDetailsResponse = z.infer<typeof details>;
