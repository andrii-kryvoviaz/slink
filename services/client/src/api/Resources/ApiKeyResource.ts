import { z } from 'zod';

import { AbstractResource } from '@slink/api/AbstractResource';
import { id } from '@slink/api/Response/Common/Fields';

const key = z.object({
  id,
  name: z.string(),
  createdAt: z.string(),
  expiresAt: z.string().nullish(),
  lastUsedAt: z.string().nullish(),
  isExpired: z.boolean(),
});
const keys = z.object({ data: z.array(key) }).transform(({ data }) => data);
const created = z.object({ key: z.string(), keyId: id, name: z.string() });

export type ApiKeyResponse = z.infer<typeof key>;
export type CreateApiKeyResponse = z.infer<typeof created>;

export type CreateApiKeyRequest = {
  name: string;
  expiresAt?: string;
};

export class ApiKeyResource extends AbstractResource {
  public getApiKeys() {
    return this.get('/user/api-keys', { response: keys });
  }

  public createApiKey(data: CreateApiKeyRequest) {
    return this.post('/user/api-keys', { response: created, json: data });
  }

  public async revokeApiKey(keyId: string): Promise<void> {
    await this.delete(`/user/api-keys/${keyId}`);
  }

  public async getShareXConfig(
    baseUrl?: string,
    apiKey?: string,
  ): Promise<unknown> {
    return this.post('/user/sharex-config', { json: { baseUrl, apiKey } });
  }
}
