import type { HttpClient } from '../HttpClient';

export interface Moment {
  formattedDate: string;
  timestamp: number;
}

export interface ShareInfo {
  shareId: string;
  shareUrl: string;
  type: 'image' | 'video' | 'collection';
  created: boolean;
  expiresAt: Moment | null;
  requiresPassword: boolean;
}

export class SharesApi {
  constructor(private http: HttpClient) {}

  async createMediaShare(
    mediaId: string,
    variant: Record<string, string> = {},
  ): Promise<ShareInfo> {
    const data = await this.http.request(
      'POST',
      `/api/media/${mediaId}/shares?${new URLSearchParams(variant)}`,
    );
    return this.toShareInfo(data);
  }

  async createCollectionShare(collectionId: string): Promise<ShareInfo> {
    const data = await this.http.request(
      'POST',
      `/api/collections/${collectionId}/shares`,
    );
    return this.toShareInfo(data);
  }

  async publishShare(shareId: string): Promise<void> {
    await this.http.request('PUT', `/api/share/${shareId}/publish`);
  }

  async unpublishShare(shareId: string): Promise<void> {
    await this.http.request('PUT', `/api/share/${shareId}/unpublish`);
  }

  async setSharePassword(
    shareId: string,
    password: string | null,
  ): Promise<void> {
    await this.http.request('PUT', `/api/share/${shareId}/password`, {
      password,
    });
  }

  async setShareExpiration(shareId: string, expiresAt: string): Promise<void> {
    await this.http.request('PUT', `/api/share/${shareId}/expiration`, {
      expiresAt,
    });
  }

  async publishMediaShare(mediaId: string): Promise<ShareInfo> {
    const share = await this.createMediaShare(mediaId);
    await this.publishShare(share.shareId);
    return this.createMediaShare(mediaId);
  }

  async publishCollectionShare(collectionId: string): Promise<ShareInfo> {
    const share = await this.createCollectionShare(collectionId);
    await this.publishShare(share.shareId);
    return this.createCollectionShare(collectionId);
  }

  getShortCode(share: ShareInfo): string | null {
    const match = share.shareUrl.match(/\/(?:i|c|v)\/([^/?#]+)/);
    return match ? match[1] : null;
  }

  getPublicShareUrl(share: ShareInfo): string {
    return share.shareUrl;
  }

  private toShareInfo(data: Record<string, unknown>): ShareInfo {
    return {
      shareId: String(data.shareId),
      shareUrl: String(data.shareUrl),
      type: data.type as ShareInfo['type'],
      created: Boolean(data.created),
      expiresAt: (data.expiresAt as Moment | null) ?? null,
      requiresPassword: Boolean(data.requiresPassword),
    };
  }
}
