import { AbstractResource, type Page } from '@slink/api/AbstractResource';
import { feed } from '@slink/api/Response/Common/ListingMetadata';
import { album } from '@slink/api/Response/Resource/ResourceResponse';
import { share } from '@slink/api/Response/Share/ShareResponse';

const collection = album.extend({ sharing: share.optional() });
const collections = feed(album);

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
    return this.post('/collections', { response: collection, json: request });
  }

  public getList(query: Page & { searchTerm?: string }) {
    return this.page('/collections', query, collections);
  }

  public getById(collectionId: string) {
    return this.get(`/collections/${collectionId}`, { response: collection });
  }

  public update(collectionId: string, request: UpdateCollectionRequest) {
    return this.patch(`/collections/${collectionId}`, {
      response: collection,
      json: request,
    });
  }

  public async remove(
    collectionId: string,
    deleteImages: boolean = false,
  ): Promise<void> {
    await this.delete(`/collections/${collectionId}`, {
      json: { deleteImages },
    });
  }
}
