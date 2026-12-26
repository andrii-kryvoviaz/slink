import { z } from 'zod';

import { AbstractResource } from '@slink/api/AbstractResource';
import { failed, processed } from '@slink/api/Response/Common/Batch';
import { id } from '@slink/api/Response/Common/Fields';
import { details } from '@slink/api/Response/Image/ImageDetailsResponse';
import * as upload from '@slink/api/Response/Image/UploadResponse';
import {
  mediaListing,
  resource,
} from '@slink/api/Response/Resource/ResourceResponse';
import { share } from '@slink/api/Response/Share/ShareResponse';

import { license } from '@slink/lib/enum/License';

const deleted = z.object({ deleted: z.array(id), failed });
const licenses = z.object({ licenses: z.array(license) });

export class ImageResource extends AbstractResource {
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
    await this.delete(`/image/${id}`, {
      json: { preserveOnDisk },
    });
  }

  public batchRemove(imageIds: string[], preserveOnDisk: boolean = false) {
    return this.delete('/images/batch-delete', {
      response: deleted,
      json: { imageIds, preserveOnDisk },
    });
  }

  public batchReassign(
    assignments: Record<
      string,
      { tagIds?: string[]; collectionIds?: string[] }
    >,
  ) {
    return this.put('/images/batch', {
      response: processed,
      json: { assignments },
    });
  }

  public getDetails(id: string) {
    return this.get(`/image/${id}/detail`, { response: details });
  }

  public async updateDetails(
    id: string,
    details: {
      description?: string;
      alt?: string;
      license?: string;
    },
  ): Promise<void> {
    await this.patch(`/image/${id}`, {
      json: details,
    });
  }

  public getMedia(id: string) {
    return this.get(`/media/${id}`, { response: resource });
  }

  public followMedia(next: string, limit: number) {
    return this.follow(next, limit, mediaListing);
  }

  public getHistory({
    limit,
    cursor,
    tagIds,
    requireAllTags,
  }: {
    limit: number;
    cursor?: string;
    tagIds: string[];
    requireAllTags: boolean;
  }) {
    return this.get('/media', {
      response: mediaListing,
      query: {
        limit,
        cursor,
        includeTags: true,
        tagIds,
        requireAllTags: requireAllTags || undefined,
      },
    });
  }

  public async adminUpdateDetails(
    id: string,
    details: {
      description?: string;
      license?: string;
    },
  ): Promise<void> {
    await this.patch(`/admin/image/${id}`, {
      json: details,
    });
  }

  public async adminRemove(
    id: string,
    preserveOnDisk: boolean = false,
  ): Promise<void> {
    await this.delete(`/admin/image/${id}`, {
      json: { preserveOnDisk },
    });
  }

  public shareImage(
    id: string,
    params: {
      width?: number;
      height?: number;
      crop?: boolean;
      format?: string;
      filter?: string;
    },
  ) {
    return this.post(`/image/${id}/share`, {
      response: share,
      query: params as Record<string, unknown>,
    });
  }

  public async publishShare(shareId: string): Promise<void> {
    await this.put(`/share/${shareId}/publish`);
  }

  public getLicenses() {
    return this.get('/licenses', { response: licenses });
  }
}
