import { AbstractResource } from '@slink/api/AbstractResource';

export class SseResource extends AbstractResource {
  public async token(topic: string): Promise<{ token: string }> {
    return this.get('/sse/token', { query: { topic } });
  }
}
