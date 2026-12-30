import { ApiClient } from '@slink/api';

import type { UploadInitResponse } from '@slink/api/Response';

import type { Format } from '@slink/lib/settings/Type/MediaFormat';
import * as formats from '@slink/lib/settings/formats';

import { deadline } from '@slink/utils/async/deadline';

export interface Options {
  tagIds: string[];
  collectionIds: string[];
  formats: Format[];
}

const timing = { chunk: 30_000, processing: 150_000 } as const;

const limits = { rate: 256 * 1024 } as const;

const allowance = (size: number, complete: boolean): number => {
  const transfer = Math.max(timing.chunk, (size / limits.rate) * 1000);
  if (complete) return transfer + timing.processing;

  return transfer;
};

export class Session {
  private used = false;

  private constructor(
    private readonly file: File,
    private readonly ticket: UploadInitResponse,
  ) {}

  static async open(
    file: File,
    { formats: known, tagIds, collectionIds }: Options,
    signal: AbortSignal,
  ): Promise<Session> {
    const ticket = await ApiClient.image.initUpload(
      {
        fileName: file.name,
        totalSize: file.size,
        mimeType: formats.mime(known, file),
        tagIds,
        collectionIds,
      },
      signal,
    );

    return new Session(file, ticket);
  }

  async send(
    signal: AbortSignal,
    progress: (percent: number) => void,
  ): Promise<string> {
    const { uploadId, token, chunkSize } = this.ticket;
    let received: number[] = [];

    if (this.used) {
      const status = await ApiClient.image.getUploadStatus(
        uploadId,
        token,
        signal,
      );
      signal.throwIfAborted();
      if (status.complete) return status.id;

      received = status.receivedChunks;
    }
    this.used = true;

    const missing = this.missing(received);
    for (const index of missing) {
      const start = index * chunkSize;
      const chunk = this.file.slice(start, start + chunkSize);
      const complete = index === missing.at(-1);

      const response = await deadline(
        (limited) =>
          ApiClient.image.putChunk(
            uploadId,
            index,
            chunk,
            token,
            { complete },
            limited,
          ),
        allowance(chunk.size, complete),
        signal,
      );
      signal.throwIfAborted();
      if ('id' in response) return response.id;

      progress(Math.round(((start + chunk.size) / this.file.size) * 100));
    }

    throw new Error('Missing upload result');
  }

  async abort(): Promise<void> {
    const { uploadId, token } = this.ticket;
    await ApiClient.image.abortUpload(uploadId, token).catch(() => {});
  }

  private missing(received: number[]): number[] {
    const { chunkSize } = this.ticket;
    const total = Math.max(1, Math.ceil(this.file.size / chunkSize));
    const known = new Set(received);
    const missing = Array.from({ length: total }, (_, index) => index).filter(
      (index) => !known.has(index),
    );
    if (missing.length) return missing;

    return [total - 1];
  }
}
