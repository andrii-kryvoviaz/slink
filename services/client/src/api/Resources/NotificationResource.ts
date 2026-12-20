import { AbstractResource } from '@slink/api/AbstractResource';
import {
  type NotificationListQuery,
  notifications,
  unread,
} from '@slink/api/Response/Notification/NotificationResponse';

export class NotificationResource extends AbstractResource {
  public getNotifications(
    page: number = 1,
    limit: number = 20,
    query: NotificationListQuery = {},
  ) {
    return this.get('/notifications', {
      response: notifications,
      query: { page, limit, ...query },
    });
  }

  public getUnreadCount() {
    return this.get('/notifications/unread-count', { response: unread });
  }

  public async markAsRead(notificationId: string): Promise<void> {
    await this.post(`/notifications/${notificationId}/read`);
  }

  public async markAllAsRead(): Promise<void> {
    await this.post('/notifications/mark-all-read');
  }
}
