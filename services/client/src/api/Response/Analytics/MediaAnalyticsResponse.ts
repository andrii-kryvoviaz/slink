import { z } from 'zod';

export const analytics = z.object({
  data: z.array(z.object({ date: z.string(), count: z.number() })),
  availableIntervals: z.record(z.string(), z.string()),
});

export type MediaAnalyticsResponse = z.infer<typeof analytics>;
