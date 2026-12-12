import { z } from 'zod';

export const storage = z.object({
  provider: z.enum(['local', 'smb', 's3']),
  adapter: z.object({
    local: z.object({ dir: z.string() }),
    smb: z.object({
      host: z.string(),
      share: z.string(),
      workgroup: z.string(),
      username: z.string(),
      password: z.string(),
    }),
    s3: z.object({
      region: z.string(),
      bucket: z.string(),
      key: z.string(),
      secret: z.string(),
      useCustomProvider: z.boolean(),
      endpoint: z
        .string()
        .nullish()
        .transform((value) => value ?? undefined),
      forcePathStyle: z.boolean(),
      useIamRole: z.boolean(),
    }),
  }),
});

export type StorageSettings = z.infer<typeof storage>;
export type StorageProvider = StorageSettings['provider'];
