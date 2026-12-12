import { z } from 'zod';

import { AbstractResource } from '@slink/api/AbstractResource';
import { id } from '@slink/api/Response/Common/Fields';
import { type Tag, tag, tags } from '@slink/api/Response/Tag/TagResponse';

export type {
  Tag,
  TagListingResponse,
} from '@slink/api/Response/Tag/TagResponse';

const created = z.object({ id });

export interface CreateTagRequest {
  name: string;
  parentId?: string;
}

export interface UpdateTagRequest {
  name: string;
  parentId?: string;
}

export interface MoveTagRequest {
  id: string;
  newParentId: string | null;
}

export type TagOrderBy = 'name' | 'path' | 'createdAt' | 'updatedAt';

export interface TagListRequest {
  limit?: number;
  orderBy?: TagOrderBy;
  order?: 'asc' | 'desc';
  page?: number;
  parentId?: string;
  searchTerm?: string;
  rootOnly?: boolean;
  includeChildren?: boolean;
}

export class TagResource extends AbstractResource {
  getList(params: TagListRequest = {}) {
    return this.get('/tags', {
      response: tags,
      query: params as Record<string, unknown>,
    });
  }

  create(data: CreateTagRequest) {
    return this.post('/tags', { response: created, json: data });
  }

  getById(id: string) {
    return this.get(`/tags/${id}`, { response: tag });
  }

  async getByIds(ids: string[]): Promise<Tag[]> {
    if (ids.length === 0) return [];

    const { data } = await this.get('/tags', {
      response: tags,
      query: { ids },
    });
    return data;
  }

  async moveTag(data: MoveTagRequest): Promise<void> {
    await this.patch('/tags/move', { json: data });
  }

  async deleteTag(id: string): Promise<void> {
    await this.delete(`/tags/${id}`);
  }

  async tagImage(imageId: string, tagId: string): Promise<void> {
    await this.post(`/images/${imageId}/tags/${tagId}`);
  }

  async untagImage(imageId: string, tagId: string): Promise<void> {
    await this.delete(`/images/${imageId}/tags/${tagId}`);
  }

  getImageTags(imageId: string) {
    return this.get(`/images/${imageId}/tags`, { response: tags });
  }
}
