import { z } from 'zod';

import { AbstractResource, type Page } from '@slink/api/AbstractResource';
import { type BatchResult, batch } from '@slink/api/Response/Common/Batch';
import { details } from '@slink/api/Response/Media/MediaDetailsResponse';
import * as upload from '@slink/api/Response/Media/UploadResponse';
import {
  mediaListing,
  resource,
} from '@slink/api/Response/Resource/ResourceResponse';

import { license } from '@slink/lib/enum/License';

const licenses = z.object({ licenses: z.array(license) });
const limits = { batch: 1000 } as const;

type Changes = { add: string[]; remove: string[] };

export class MediaResource extends AbstractResource {
  public initUpload(
    params: {
      fileName: string;
      totalSize: number;
      mimeType: string;
      isPublic?: boolean;
      description?: string;
      tagIds?: string[];
      collectionIds?: string[];
    },
    signal?: AbortSignal,
  ) {
    return this.post('/upload/chunked', {
      json: params,
      signal,
      response: upload.init,
      invalid: 'Invalid upload session',
    });
  }

  public putChunk(
    uploadId: string,
    index: number,
    chunk: Blob,
    token: string,
    options: { complete?: boolean } = {},
    signal?: AbortSignal,
  ) {
    const headers: Record<string, string> = {
      'X-Upload-Token': token,
      'Content-Type': 'application/octet-stream',
    };

    if (options.complete) {
      headers['X-Upload-Complete'] = 'true';
    }

    return this.put(`/upload/chunked/${uploadId}/${index}`, {
      body: chunk,
      headers,
      signal,
      response: options.complete ? upload.complete : upload.chunk,
      invalid: 'Invalid upload response',
    });
  }

  public getUploadStatus(
    uploadId: string,
    token: string,
    signal?: AbortSignal,
  ) {
    return this.get(`/upload/chunked/${uploadId}`, {
      headers: { 'X-Upload-Token': token },
      signal,
      response: upload.status,
      invalid: 'Invalid upload status',
    });
  }

  public async abortUpload(uploadId: string, token: string): Promise<void> {
    await this.delete(`/upload/chunked/${uploadId}`, {
      headers: { 'X-Upload-Token': token },
    });
  }

  public async remove(
    id: string,
    preserveOnDisk: boolean = false,
  ): Promise<void> {
    await this.delete(`/media/${id}`, {
      json: { preserveOnDisk },
    });
  }

  public batchTags(ids: string[], changes: Changes) {
    return this.batch('tags', ids, changes);
  }

  public batchCollections(ids: string[], changes: Changes) {
    return this.batch('collections', ids, changes);
  }

  public batchVisibility(ids: string[], isPublic: boolean) {
    return this.batch('visibility', ids, { isPublic });
  }

  public batchDelete(ids: string[], preserveOnDisk: boolean = false) {
    return this.batch('delete', ids, { preserveOnDisk });
  }

  private async batch(
    operation: 'tags' | 'collections' | 'visibility' | 'delete',
    ids: string[],
    body: object,
  ): Promise<BatchResult> {
    const result: BatchResult = { processed: [], failed: [] };
    for (let start = 0; start < ids.length; start += limits.batch) {
      try {
        const { processed, failed } = await this.post(
          `/media/batch/${operation}`,
          {
            response: batch,
            json: { ids: ids.slice(start, start + limits.batch), ...body },
          },
        );
        result.processed.push(...processed);
        result.failed.push(...failed);
      } catch (cause) {
        if (start === 0) throw cause;
        const rest = ids.slice(start);
        result.failed.push(
          ...rest.map((id) => ({ id, reason: 'failed' as const })),
        );
        break;
      }
    }
    return result;
  }

  public getDetails(id: string) {
    return this.get(`/media/${id}`, { response: details });
  }

  public async updateDetails(
    id: string,
    details: {
      description?: string;
      alt?: string;
      license?: string;
    },
  ): Promise<void> {
    await this.patch(`/media/${id}`, {
      json: details,
    });
  }

  public getMedia(id: string) {
    return this.get(`/media/${id}`, { response: resource });
  }

  public getHistory({
    tagIds,
    requireAllTags,
    ...page
  }: Page & { tagIds: string[]; requireAllTags: boolean }) {
    return this.page(
      '/media',
      {
        ...page,
        includeTags: true,
        tagIds,
        requireAllTags: requireAllTags || undefined,
      },
      mediaListing,
    );
  }

  public async adminRemove(
    id: string,
    preserveOnDisk: boolean = false,
  ): Promise<void> {
    await this.delete(`/admin/media/${id}`, {
      json: { preserveOnDisk },
    });
  }

  public getLicenses() {
    return this.get('/licenses', { response: licenses });
  }
}
