import type { HttpClient } from '@e2e/helpers/api/HttpClient';
import { type Sample, sample } from '@e2e/helpers/sample';
import { createUniquePng } from '@e2e/helpers/uniqueImage';
import { containers, createUniqueVideo } from '@e2e/helpers/uniqueVideo';
import { expect } from '@playwright/test';
import path from 'path';

const timing = { poster: 30_000 } as const;

export interface ImageDetail {
  id: string;
  fileName: string;
  mimeType: string;
}

export interface MediaSummary {
  id: string;
  type: string;
  views: number;
  media: {
    mimeType: string;
    width: number;
    height: number;
    size: number;
    duration?: number;
  };
}

export interface TagNode {
  id: string;
  name: string;
  path: string;
  children?: TagNode[];
}

export interface CollectionSummary {
  id: string;
  name: string;
}

export interface CollectionItemSummary {
  itemId: string;
  url: string | null;
}

export class ContentApi {
  constructor(private http: HttpClient) {}

  async listCollections(): Promise<CollectionSummary[]> {
    const data = await this.http.request('GET', '/api/collections');
    const items = (data?.data ?? data ?? []) as Array<{
      id: unknown;
      collection: { name: unknown };
    }>;

    return items.map(({ id, collection }) => ({
      id: String(id),
      name: String(collection.name),
    }));
  }

  async getCollection(id: string): Promise<{ status: number; data: unknown }> {
    return this.http.requestRaw('GET', `/api/collections/${id}`);
  }

  async getCollectionSharing(id: string): Promise<{ shareUrl: string } | null> {
    const { data } = await this.getCollection(id);
    const payload = (data as { data?: unknown })?.data ?? data;
    const sharing = (payload as { sharing?: unknown })?.sharing;

    if (!sharing || typeof sharing !== 'object') {
      return null;
    }

    return { shareUrl: String((sharing as { shareUrl?: unknown }).shareUrl) };
  }

  async getCollectionItems(id: string): Promise<CollectionItemSummary[]> {
    const listing: {
      data: Array<{ resource: { id: string; media?: { url?: string } } }>;
    } = await this.http.request('GET', `/api/feeds/${id}/items`);

    return listing.data.map(({ resource }) => ({
      itemId: resource.id,
      url: resource.media?.url ?? null,
    }));
  }

  async getMedia(id: string): Promise<MediaSummary> {
    return this.http.request('GET', `/api/media/${id}`);
  }

  async listMedia(limit = 100): Promise<MediaSummary[]> {
    const listing: { data: MediaSummary[] } = await this.http.request(
      'GET',
      `/api/media?limit=${limit}`,
    );
    return listing.data;
  }

  listHistoryIds(limit = 100): Promise<string[]> {
    return this.ids(`/api/media?limit=${limit}`);
  }

  async publicIds(limit: number): Promise<string[]> {
    const listing: { data: Array<{ resource: { id: string } }> } =
      await this.http.request('GET', this.explore(limit));
    return listing.data.map((item) => item.resource.id);
  }

  itemIds(limit: number): Promise<string[]> {
    return this.ids(this.explore(limit));
  }

  private explore(limit: number): string {
    return `/api/feeds/explore/items?limit=${limit}`;
  }

  private async ids(path: string): Promise<string[]> {
    const listing: { data: Array<{ id: string }> } = await this.http.request(
      'GET',
      path,
    );
    return listing.data.map((item) => item.id);
  }

  async getImage(imageId: string): Promise<{ status: number; data: unknown }> {
    return this.http.requestRaw('GET', `/api/media/${imageId}`);
  }

  async getImageContent(
    imageId: string,
    format: string,
    params: Record<string, string>,
  ): Promise<number> {
    const query = new URLSearchParams(params);
    const { status } = await this.http.requestRaw(
      'GET',
      `/api/media/${imageId}.${format}?${query}`,
    );

    return status;
  }

  async getImageDetail(imageId: string): Promise<ImageDetail> {
    const detail: {
      id: string;
      media: { fileName: string; mimeType: string };
    } = await this.http.request('GET', `/api/media/${imageId}`);

    return {
      id: detail.id,
      fileName: detail.media.fileName,
      mimeType: detail.media.mimeType,
    };
  }

  async getImageVisibility(imageId: string): Promise<boolean> {
    const detail = await this.http.request('GET', `/api/media/${imageId}`);

    return Boolean(detail.isPublic);
  }

  async setMediaVisibility(
    imageIds: string[],
    isPublic: boolean,
  ): Promise<void> {
    await this.place(isPublic ? 'POST' : 'DELETE', 'explore', imageIds);
  }

  private async place(
    method: 'POST' | 'DELETE',
    feed: string,
    resourceIds: string[],
  ): Promise<void> {
    const result = await this.http.request(method, `/api/feeds/${feed}/items`, {
      resourceIds,
    });

    if (result.failed.length > 0) {
      throw new Error(`Feed update failed: ${JSON.stringify(result)}`);
    }
  }

  async updateImage(
    imageId: string,
    changes: { description?: string; alt?: string },
  ): Promise<void> {
    await this.http.request('PATCH', `/api/media/${imageId}`, changes);
  }

  async deleteImage(imageId: string): Promise<void> {
    await this.http.request('DELETE', `/api/media/${imageId}`, {
      preserveOnDisk: false,
    });
  }

  async getImageTagIds(imageId: string): Promise<string[]> {
    const data = await this.http.request('GET', `/api/media/${imageId}/tags`);
    const items = (data?.data ?? data ?? []) as Array<{ id: unknown }>;

    return items.map((item) => String(item.id));
  }

  async uploadImage(
    options: {
      isPublic?: boolean;
      file?: Blob;
      fileName?: string;
      field?: 'file' | 'image';
    } = {},
  ): Promise<string> {
    const unique = createUniquePng();
    const {
      isPublic = false,
      fileName = unique.name,
      field = 'image',
    } = options;

    const blob =
      options.file ??
      new Blob([Uint8Array.from(unique.buffer)], {
        type: 'image/png',
      });

    const form = new FormData();
    form.append(field, blob, fileName);
    form.append('isPublic', isPublic ? '1' : '0');

    const data = await this.http.postForm('/api/media', form);
    return data.id ?? data.data?.id ?? data;
  }

  async uploadVideo(
    fixture: Sample,
    options: { isPublic?: boolean; pending?: boolean } = {},
  ): Promise<string> {
    const { buffer, name, type } = createUniqueVideo(fixture);

    const id = await this.uploadImage({
      isPublic: options.isPublic,
      file: new Blob([Uint8Array.from(buffer)], { type }),
      fileName: name,
    });

    if (!options.pending) {
      await this.awaitPoster(id);
    }

    return id;
  }

  uploadSample(
    name: Sample,
    options: { isPublic?: boolean; fileName?: string } = {},
  ): Promise<string> {
    const { isPublic, fileName = name } = options;
    const { type } = containers[path.extname(name) as keyof typeof containers];

    return this.uploadImage({
      isPublic,
      file: new Blob([Uint8Array.from(sample(name))], { type }),
      fileName,
    });
  }

  async awaitPoster(videoId: string): Promise<void> {
    await expect
      .poll(
        async () => {
          const { data } = await this.getImage(videoId);
          return (data as { media: { poster?: string } }).media.poster;
        },
        { timeout: timing.poster },
      )
      .toBe('ready');
  }

  async createCollection(options: {
    name: string;
    description?: string;
  }): Promise<string> {
    const data = await this.http.request('POST', '/api/collections', {
      name: options.name,
      description: options.description ?? '',
    });

    return data?.id ?? data?.data?.id ?? data;
  }

  async renameCollection(id: string, name: string): Promise<void> {
    await this.http.request('PATCH', `/api/collections/${id}`, { name });
  }

  async deleteCollection(
    id: string,
    options: { deleteMedia?: boolean } = {},
  ): Promise<void> {
    const { deleteMedia = false } = options;

    await this.http.request('DELETE', `/api/collections/${id}`, {
      deleteMedia,
    });
  }

  async createTag(name: string): Promise<string> {
    const data = await this.http.request('POST', '/api/tags', { name });

    return data?.id ?? data?.data?.id ?? data;
  }

  async postTag(body: {
    name: string;
    parentId?: string;
  }): Promise<{ status: number; data: unknown }> {
    return this.http.requestRaw('POST', '/api/tags', body);
  }

  async getTagTree(): Promise<TagNode[]> {
    const data = await this.http.request(
      'GET',
      '/api/tags?rootOnly=1&includeChildren=1&limit=100',
    );

    return (data?.data ?? data ?? []) as TagNode[];
  }

  async tagImage(imageId: string, tagId: string): Promise<void> {
    await this.http.request('POST', `/api/media/${imageId}/tags/${tagId}`);
  }

  async untagImage(imageId: string, tagId: string): Promise<void> {
    await this.http.request('DELETE', `/api/media/${imageId}/tags/${tagId}`);
  }

  async createComment(imageId: string, content: string): Promise<string> {
    return this.postComment(imageId, { content });
  }

  async createReply(
    imageId: string,
    parentCommentId: string,
    content: string,
  ): Promise<string> {
    return this.postComment(imageId, {
      content,
      referencedCommentId: parentCommentId,
    });
  }

  async editComment(
    imageId: string,
    commentId: string,
    content: string,
  ): Promise<void> {
    await this.http.request(
      'PATCH',
      `/api/media/${imageId}/comments/${commentId}`,
      { content },
    );
  }

  async deleteComment(imageId: string, commentId: string): Promise<void> {
    await this.http.request(
      'DELETE',
      `/api/media/${imageId}/comments/${commentId}`,
    );
  }

  async bookmarkImage(imageId: string): Promise<void> {
    await this.http.request('POST', `/api/media/${imageId}/bookmark`);
  }

  private async postComment(
    imageId: string,
    body: { content: string; referencedCommentId?: string },
  ): Promise<string> {
    const data = await this.http.request(
      'POST',
      `/api/media/${imageId}/comments`,
      body,
    );

    return data?.id ?? data?.data?.id ?? data;
  }

  async addImageToCollection(
    collectionId: string,
    imageId: string,
  ): Promise<void> {
    await this.place('POST', collectionId, [imageId]);
  }
}
