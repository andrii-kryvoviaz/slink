import { z } from 'zod';

export const customization = z.object({
  siteName: z.string(),
  siteDescription: z.string(),
  logoUrl: z.string(),
});

export type CustomizationSettings = z.infer<typeof customization>;
