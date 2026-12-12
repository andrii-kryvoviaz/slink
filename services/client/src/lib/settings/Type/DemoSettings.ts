import { z } from 'zod';

export const demo = z.object({
  enabled: z.boolean(),
  demoUsername: z.string(),
  demoPassword: z.string(),
  demoEmail: z.string().optional(),
  demoDisplayName: z.string().optional(),
});

export type DemoSettings = z.infer<typeof demo>;
