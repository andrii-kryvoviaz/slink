import type { HttpClient } from '@e2e/helpers/api/HttpClient';
import { createUniquePng } from '@e2e/helpers/uniqueImage';

export interface ImageDetail {
  id: string;
  fileName: string;
  mimeType: string;
}

export interface TagNode {
  id: string;
  name: string;
  path: string;
  children?: TagNode[];
}

export interface CollectionSummary {
  id: string;
}

export interface CollectionItemSummary {
  itemId: string;
  url: string | null;
}

export class ContentApi {
  constructor(private http: HttpClient) {}

  async listCollections(): Promise<CollectionSummary[]> {
    const data = await this.http.request('GET', '/api/collections');
    const items = (data?.data ?? data ?? []) as Array<{ id: unknown }>;

    return items.map((item) => ({ id: String(item.id) }));
  }

  async getCollection(id: string): Promise<{ status: number; data: unknown }> {
    return this.http.requestRaw('GET', `/api/collection/${id}`);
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
    const data = await this.http.request('GET', `/api/collection/${id}/items`);
    const items = (data?.data ?? data ?? []) as Array<{
      itemId: unknown;
      url?: unknown;
    }>;

    return items.map((item) => ({
      itemId: String(item.itemId),
      url: typeof item.url === 'string' ? item.url : null,
    }));
  }

  listHistoryIds(limit = 100): Promise<string[]> {
    return this.ids(`/api/images/history?limit=${limit}`);
  }

  publicIds(limit: number): Promise<string[]> {
    return this.ids(`/api/images?limit=${limit}&orderBy=attributes.createdAt`);
  }

  private async ids(path: string): Promise<string[]> {
    const listing: { data: Array<{ id: string }> } = await this.http.request(
      'GET',
      path,
    );
    return listing.data.map((item) => item.id);
  }

  async getImage(imageId: string): Promise<{ status: number; data: unknown }> {
    return this.http.requestRaw('GET', `/api/image/${imageId}/detail`);
  }

  async getImageContent(
    imageId: string,
    format: string,
    params: Record<string, string>,
  ): Promise<number> {
    const query = new URLSearchParams(params);
    const { status } = await this.http.requestRaw(
      'GET',
      `/api/image/${imageId}.${format}?${query}`,
    );

    return status;
  }

  async getImageDetail(imageId: string): Promise<ImageDetail> {
    const data = await this.http.request('GET', `/api/image/${imageId}/detail`);
    const payload = data?.data ?? data;

    return {
      id: String(payload.id),
      fileName: String(payload.fileName),
      mimeType: String(payload.mimeType),
    };
  }

  async getImageVisibility(imageId: string): Promise<boolean> {
    const data = await this.http.request('GET', `/api/image/${imageId}/detail`);
    const payload = data?.data ?? data;

    return Boolean(payload.isPublic);
  }

  async setMediaVisibility(
    imageIds: string[],
    isPublic: boolean,
  ): Promise<void> {
    const result = await this.http.request('PATCH', '/api/images/batch', {
      imageIds,
      isPublic,
    });

    if (
      !Array.isArray(result?.processed) ||
      result.failed?.length !== 0 ||
      imageIds.some((imageId) => !result.processed.includes(imageId))
    ) {
      throw new Error(
        `Media visibility update failed: ${JSON.stringify(result)}`,
      );
    }
  }

  async updateImage(
    imageId: string,
    changes: { description?: string; alt?: string },
  ): Promise<void> {
    await this.http.request('PATCH', `/api/image/${imageId}`, changes);
  }

  async deleteImage(imageId: string): Promise<void> {
    await this.http.request('DELETE', `/api/image/${imageId}`, {
      preserveOnDisk: false,
    });
  }

  async getImageTagIds(imageId: string): Promise<string[]> {
    const data = await this.http.request('GET', `/api/images/${imageId}/tags`);
    const items = (data?.data ?? data ?? []) as Array<{ id: unknown }>;

    return items.map((item) => String(item.id));
  }

  async uploadImage(
    options: { isPublic?: boolean; file?: Blob; fileName?: string } = {},
  ): Promise<string> {
    const unique = createUniquePng();
    const { isPublic = false, fileName = unique.name } = options;

    const blob =
      options.file ??
      new Blob([Uint8Array.from(unique.buffer)], {
        type: 'image/png',
      });

    const form = new FormData();
    form.append('image', blob, fileName);
    form.append('isPublic', isPublic ? '1' : '0');

    const data = await this.http.postForm('/api/upload', form);
    return data.id ?? data.data?.id ?? data;
  }

  async createCollection(options: {
    name: string;
    description?: string;
  }): Promise<string> {
    const data = await this.http.request('POST', '/api/collection', {
      name: options.name,
      description: options.description ?? '',
    });

    return data?.id ?? data?.data?.id ?? data;
  }

  async deleteCollection(
    id: string,
    options: { deleteImages?: boolean } = {},
  ): Promise<void> {
    const { deleteImages = false } = options;

    await this.http.request('DELETE', '/api/collection', { id, deleteImages });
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

  async moveTag(
    id: string,
    newParentId: string | null,
  ): Promise<{ status: number; data: unknown }> {
    return this.http.requestRaw('PATCH', '/api/tags/move', { id, newParentId });
  }

  async getTagTree(): Promise<TagNode[]> {
    const data = await this.http.request(
      'GET',
      '/api/tags?rootOnly=1&includeChildren=1&limit=100',
    );

    return (data?.data ?? data ?? []) as TagNode[];
  }

  async getTag(id: string): Promise<TagNode> {
    const data = await this.http.request('GET', `/api/tags/${id}`);

    return (data?.data ?? data) as TagNode;
  }

  async tagImage(imageId: string, tagId: string): Promise<void> {
    await this.http.request('POST', `/api/images/${imageId}/tags/${tagId}`);
  }

  async untagImage(imageId: string, tagId: string): Promise<void> {
    await this.http.request('DELETE', `/api/images/${imageId}/tags/${tagId}`);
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

  async editComment(commentId: string, content: string): Promise<void> {
    await this.http.request('PATCH', `/api/comment/${commentId}`, { content });
  }

  async deleteComment(commentId: string): Promise<void> {
    await this.http.request('DELETE', `/api/comment/${commentId}`);
  }

  async bookmarkImage(imageId: string): Promise<void> {
    await this.http.request('POST', `/api/image/${imageId}/bookmark`);
  }

  private async postComment(
    imageId: string,
    body: { content: string; referencedCommentId?: string },
  ): Promise<string> {
    const data = await this.http.request(
      'POST',
      `/api/image/${imageId}/comments`,
      body,
    );

    return data?.id ?? data?.data?.id ?? data;
  }

  async addImageToCollection(
    collectionId: string,
    imageId: string,
  ): Promise<void> {
    await this.http.request(
      'POST',
      `/api/collection/${collectionId}/items/${imageId}`,
    );
  }
}
