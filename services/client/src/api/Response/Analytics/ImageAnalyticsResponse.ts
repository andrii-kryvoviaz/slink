import { z } from 'zod';

export const images = z.object({
  data: z.array(z.object({ date: z.string(), count: z.number() })),
  availableIntervals: z.record(z.string(), z.string()),
});

export type ImageAnalyticsResponse = z.infer<typeof images>;
