import { AbstractResource } from '@slink/api/AbstractResource';
import { processed } from '@slink/api/Response/Common/Batch';
import {
  type FeedItemsResponse,
  items,
} from '@slink/api/Response/Feed/FeedResponse';

import type { SearchFilter } from '@slink/utils/url';

export type FeedItemsQuery = SearchFilter & {
  limit: number;
  cursor?: string;
  type?: readonly string[];
};

const limits = { items: 100 } as const;

export class FeedResource extends AbstractResource {
  public getItems(feed: string, query: FeedItemsQuery) {
    return this.fill(query.limit, (limit) =>
      this.get(`/feeds/${feed}/items`, {
        response: items,
        query: { ...query, limit },
      }),
    );
  }

  public followItems(next: string, limit: number) {
    return this.fill(limit, (limit) => this.follow(next, limit, items));
  }

  private async fill(
    limit: number,
    read: (limit: number) => Promise<FeedItemsResponse>,
  ): Promise<FeedItemsResponse> {
    const page = await read(Math.min(limit, limits.items));
    const { next } = page.meta;
    if (limit <= limits.items || !next) return page;
    const rest = await this.followItems(next, limit - limits.items);
    return { data: [...page.data, ...rest.data], meta: rest.meta };
  }

  public add(feed: string, resourceIds: string[]) {
    return this.post(`/feeds/${feed}/items`, {
      response: processed,
      json: { resourceIds },
    });
  }

  public remove(feed: string, resourceIds: string[]) {
    return this.delete(`/feeds/${feed}/items`, {
      response: processed,
      json: { resourceIds },
    });
  }

  public expose(resourceIds: string[], visible: boolean) {
    if (visible) return this.add('explore', resourceIds);
    return this.remove('explore', resourceIds);
  }
}
