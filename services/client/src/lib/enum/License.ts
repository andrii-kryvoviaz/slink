import { z } from 'zod';

export const license = z.object({
  id: z.string(),
  title: z.string(),
  name: z.string(),
  description: z.string(),
  url: z.string().nullable(),
  isCreativeCommons: z.boolean(),
});

export type License = z.infer<typeof license>;

export const licenses = [
  'all-rights-reserved',
  'public-domain',
  'cc0',
  'cc-by',
  'cc-by-sa',
  'cc-by-nc',
  'cc-by-nc-sa',
  'cc-by-nd',
  'cc-by-nc-nd',
] as const;

export type LicenseId = (typeof licenses)[number];
