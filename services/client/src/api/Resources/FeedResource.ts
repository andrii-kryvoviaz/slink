import { AbstractResource } from '@slink/api/AbstractResource';
import { processed } from '@slink/api/Response/Common/Batch';

export class FeedResource extends AbstractResource {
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
