import { z } from 'zod';

import { AbstractResource } from '@slink/api/AbstractResource';

const token = z.object({ token: z.string().min(1) });

export class SseResource extends AbstractResource {
  public token(topic: string[]) {
    return this.get('/sse/token', { response: token, query: { topic } });
  }
}
