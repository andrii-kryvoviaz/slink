import { AbstractResource } from '@slink/api/AbstractResource';
import { analytics } from '@slink/api/Response/Analytics/MediaAnalyticsResponse';
import { counts } from '@slink/api/Response/Analytics/UserAnalyticsResponse';

export class AnalyticsResource extends AbstractResource {
  public getUserAnalytics() {
    return this.get('/analytics/user', { response: counts });
  }

  public getMediaAnalytics({ dateInterval }: { dateInterval?: string } = {}) {
    const query = dateInterval ? { dateInterval } : {};

    return this.get(`/analytics/media`, { response: analytics, query });
  }
}
