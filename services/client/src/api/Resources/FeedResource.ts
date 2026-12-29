import { AbstractResource, type Page } from '@slink/api/AbstractResource';
import { batch } from '@slink/api/Response/Common/Batch';
import {
  type FeedItemsResponse,
  items,
} from '@slink/api/Response/Feed/FeedResponse';
import { resource } from '@slink/api/Response/Resource/ResourceResponse';

import type { SearchFilter } from '@slink/utils/url';

export type FeedItemsQuery = SearchFilter & Page;

const limits = { items: 100 } as const;

export class FeedResource extends AbstractResource {
  public async getItems(
    feed: string,
    query: FeedItemsQuery,
  ): Promise<FeedItemsResponse> {
    const { limit } = query;
    const page = await this.page(
      `/feeds/${feed}/items`,
      { ...query, limit: Math.min(limit, limits.items) },
      items,
    );
    const { next } = page.meta;
    if (limit <= limits.items || !next) return page;
    const rest = await this.getItems(feed, {
      next,
      limit: limit - limits.items,
    });
    return { data: [...page.data, ...rest.data], meta: rest.meta };
  }

  public getItem(feed: string, id: string) {
    return this.get(`/feeds/${feed}/items/${id}`, { response: resource });
  }

  public add(feed: string, resourceIds: string[]) {
    return this.post(`/feeds/${feed}/items`, {
      response: batch,
      json: { resourceIds },
    });
  }

  public remove(feed: string, resourceIds: string[]) {
    return this.delete(`/feeds/${feed}/items`, {
      response: batch,
      json: { resourceIds },
    });
  }

  public expose(resourceIds: string[], visible: boolean) {
    if (visible) return this.add('explore', resourceIds);
    return this.remove('explore', resourceIds);
  }
}
