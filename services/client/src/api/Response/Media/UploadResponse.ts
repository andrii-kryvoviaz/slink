import { z } from 'zod';

const id = z.uuid();
const index = z.int().nonnegative();

export const init = z.object({
  uploadId: id,
  token: z.string().min(1),
  chunkSize: z.int().positive(),
});

export const chunk = z.object({ index });
export const complete = z.object({ id });

const session = z.object({
  uploadId: id,
  fileName: z.string(),
  totalSize: z.int().nonnegative(),
  receivedChunks: z.array(index),
});

export const status = z.discriminatedUnion('complete', [
  session.extend({ complete: z.literal(false) }),
  session.extend({ complete: z.literal(true), ...complete.shape }),
]);

export type UploadInitResponse = z.infer<typeof init>;
export type UploadChunkResponse = z.infer<typeof chunk>;
export type UploadCompleteResponse = z.infer<typeof complete>;
export type UploadStatusResponse = z.infer<typeof status>;
