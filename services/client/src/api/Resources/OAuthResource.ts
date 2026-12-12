import { z } from 'zod';

import { AbstractResource } from '@slink/api/AbstractResource';

const provider = z.object({
  name: z.string(),
  slug: z.string(),
  type: z.string(),
  clientId: z.string(),
  discoveryUrl: z.string(),
  scopes: z.string(),
  enabled: z.boolean(),
  registrationPolicy: z.enum(['inherit', 'allowed', 'blocked']),
  approvalPolicy: z.enum(['inherit', 'required', 'none']),
});

const details = provider.extend({
  id: z.string(),
  sortOrder: z.number(),
});
const listing = z.object({ data: z.array(details).nullish() });
const create = provider.extend({
  clientSecret: z
    .string()
    .optional()
    .transform((value) => (value?.trim() ? value : undefined)),
});
const update = create.partial();

export type OAuthProviderDetails = z.output<typeof details>;
export type OAuthRegistrationPolicy =
  OAuthProviderDetails['registrationPolicy'];
export type OAuthApprovalPolicy = OAuthProviderDetails['approvalPolicy'];
export type OAuthProviderFormData = z.input<typeof create>;
export type ProviderUpdate = z.input<typeof update>;

export class OAuthResource extends AbstractResource {
  public async list() {
    const response = await this.get('/admin/oauth/providers', {
      response: listing,
    });
    return response.data ?? [];
  }

  public async create(data: OAuthProviderFormData): Promise<void> {
    await this.post('/admin/oauth/providers', {
      json: create.parse(data),
    });
  }

  public async update(id: string, data: ProviderUpdate): Promise<void> {
    await this.put(`/admin/oauth/providers/${id}`, {
      json: update.parse(data),
    });
  }

  public async remove(id: string): Promise<void> {
    await this.delete(`/admin/oauth/providers/${id}`);
  }

  public async move(id: string, position: number): Promise<void> {
    await this.patch(`/admin/oauth/providers/sort-order`, {
      json: { id, position },
    });
  }
}
