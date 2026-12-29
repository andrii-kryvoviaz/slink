import { AbstractResource, type Page } from '@slink/api/AbstractResource';
import {
  type ShareListQuery,
  shares,
} from '@slink/api/Response/Share/ShareListItemResponse';
import { share } from '@slink/api/Response/Share/ShareResponse';

import type { PreviewParams } from '@slink/utils/url';

export type Target = { type: 'media' | 'collections'; id: string };

export class ShareResource extends AbstractResource {
  public list(query: Page & ShareListQuery) {
    return this.page('/shares', query, shares);
  }

  public create({ type, id }: Target, query: PreviewParams = {}) {
    return this.post(`/${type}/${id}/shares`, { response: share, query });
  }

  public listOf({ type, id }: Target, query: Page & ShareListQuery) {
    return this.page(`/${type}/${id}/shares`, query, shares);
  }

  public async publish(shareId: string): Promise<void> {
    await this.put(`/share/${shareId}/publish`);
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
