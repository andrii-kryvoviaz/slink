import { z } from 'zod';

import { AbstractResource } from '@slink/api/AbstractResource';
import { login } from '@slink/api/Response/Auth/LoginResponse';
import { id } from '@slink/api/Response/Common/Fields';

const provider = z.object({ id, name: z.string(), slug: z.string() });
const providers = z
  .object({ data: z.array(provider) })
  .transform(({ data }) => data);
const authorization = z.object({
  authorizationUrl: z.url(),
  state: z.string(),
});
const approval = z.object({ approval_required: z.literal(true), userId: id });
const link = z.object({
  link_required: z.literal(true),
  token: z.string(),
  email: z.string(),
});
const session = z.union([login, approval]);
const token = z.union([login, approval, link]);

export type SsoProvider = z.infer<typeof provider>;
export type SsoAuthorizeResponse = z.infer<typeof authorization>;
export type SsoApprovalRequired = z.infer<typeof approval>;
export type SsoLinkRequired = z.infer<typeof link>;
export type SsoSessionResponse = z.infer<typeof session>;
export type SsoTokenResponse = z.infer<typeof token>;

export class SsoResource extends AbstractResource {
  public getProviders() {
    return this.get('/auth/sso/providers', { response: providers });
  }

  public authorize(data: { provider: string; code_challenge: string }) {
    return this.post('/auth/sso/authorize', {
      response: authorization,
      json: data,
    });
  }

  public token(data: {
    code: string;
    state: string;
    code_verifier: string;
    iss: string | null;
  }) {
    return this.post('/auth/sso/token', { response: token, json: data });
  }

  public link(data: { token: string; password: string }) {
    return this.post('/auth/sso/link', { response: session, json: data });
  }
}
