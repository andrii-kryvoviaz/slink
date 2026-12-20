import { AbstractResource } from '@slink/api/AbstractResource';
import { images } from '@slink/api/Response/Analytics/ImageAnalyticsResponse';
import { counts } from '@slink/api/Response/Analytics/UserAnalyticsResponse';

export class AnalyticsResource extends AbstractResource {
  public getUserAnalytics() {
    return this.get('/analytics/user', { response: counts });
  }

  public getImageAnalytics({ dateInterval }: { dateInterval?: string } = {}) {
    const query = dateInterval ? { dateInterval } : {};

    return this.get(`/analytics/image`, { response: images, query });
  }
}
