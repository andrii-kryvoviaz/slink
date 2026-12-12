import { z } from 'zod';

import { AbstractResource } from '@slink/api/AbstractResource';

const usage = z.object({
  provider: z.string(),
  usedBytes: z.number(),
  totalBytes: z.number().nullable(),
  fileCount: z.number(),
  usagePercentage: z.number().nullable(),
  cacheBytes: z.number(),
  cacheFileCount: z.number(),
});
const cleared = z.object({ cleared: z.number(), message: z.string() });

export type StorageUsageResponse = z.infer<typeof usage>;
export type ClearCacheResponse = z.infer<typeof cleared>;

export class StorageResource extends AbstractResource {
  public getUsage() {
    return this.get('/storage/usage', { response: usage.optional() });
  }

  public clearCache() {
    return this.delete('/storage/cache', { response: cleared });
  }
}
