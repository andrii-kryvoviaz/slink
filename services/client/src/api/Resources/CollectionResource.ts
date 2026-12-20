import { AbstractResource } from '@slink/api/AbstractResource';
import {
  collection,
  collections,
  items,
} from '@slink/api/Response/Collection/CollectionResponse';
import { share } from '@slink/api/Response/Share/ShareResponse';

export interface CreateCollectionRequest {
  name: string;
  description?: string;
}

export interface UpdateCollectionRequest {
  name?: string;
  description?: string;
}

export class CollectionResource extends AbstractResource {
  public create(request: CreateCollectionRequest) {
    return this.post('/collection', { response: collection, json: request });
  }

  public getList(limit: number = 12, cursor?: string, searchTerm?: string) {
    const query: Record<string, unknown> = { limit };
    if (cursor) query.cursor = cursor;
    if (searchTerm) query.searchTerm = searchTerm;
    return this.get('/collections', { response: collections, query });
  }

  public getById(collectionId: string) {
    return this.get(`/collection/${collectionId}`, { response: collection });
  }

  public update(collectionId: string, request: UpdateCollectionRequest) {
    return this.patch('/collection', {
      response: collection,
      json: { id: collectionId, ...request },
    });
  }

  public async remove(
    collectionId: string,
    deleteImages: boolean = false,
  ): Promise<void> {
    await this.delete('/collection', {
      json: { id: collectionId, deleteImages },
    });
  }

  public getItems(collectionId: string, cursor?: string, limit?: number) {
    return this.get(`/collection/${collectionId}/items`, {
      response: items,
      query: { cursor, limit },
    });
  }

  public async addItem(collectionId: string, itemId: string): Promise<void> {
    await this.post(`/collection/${collectionId}/items/${itemId}`);
  }

  public async removeItem(collectionId: string, itemId: string): Promise<void> {
    await this.delete(`/collection/${collectionId}/items/${itemId}`);
  }

  public async reorderItems(
    collectionId: string,
    orderedItemIds: string[],
  ): Promise<void> {
    await this.patch('/collection/items/order', {
      json: { collectionId, orderedItemIds },
    });
  }

  public share(collectionId: string) {
    return this.post(`/collection/${collectionId}/share`, { response: share });
  }
}
