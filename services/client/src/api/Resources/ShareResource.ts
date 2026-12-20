import { AbstractResource } from '@slink/api/AbstractResource';
import {
  type ShareListQuery,
  shares,
} from '@slink/api/Response/Share/ShareListItemResponse';

export class ShareResource extends AbstractResource {
  public list(params: ShareListQuery = {}) {
    return this.get('/shares', {
      response: shares,
      query: params as Record<string, unknown>,
    });
  }

  public async unpublish(shareId: string): Promise<void> {
    await this.put(`/share/${shareId}/unpublish`);
  }

  public async setExpiration(
    shareId: string,
    expiresAt: Date | null,
  ): Promise<void> {
    await this.put(`/share/${shareId}/expiration`, {
      json: { expiresAt: expiresAt?.toISOString() ?? null },
    });
  }

  public async setPassword(
    shareId: string,
    password: string | null,
  ): Promise<void> {
    await this.put(`/share/${shareId}/password`, {
      json: { password },
    });
  }

  public async unlock(shareId: string, password: string): Promise<void> {
    await this.post(`/share/${shareId}/unlock`, {
      json: { password },
    });
  }
}
