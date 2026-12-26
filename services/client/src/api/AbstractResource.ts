import { z } from 'zod';

import type { Client } from '@slink/api/Client';
import type { RequestOptions } from '@slink/api/Type/RequestOptions';

type Options<S extends z.ZodType = z.ZodType> = RequestOptions & {
  response: S;
  invalid?: string;
};

const raw = z.unknown();
const origin = '/api';

function request(client: Client, method: string) {
  function send<S extends z.ZodType>(
    path: string,
    options: Options<S>,
  ): Promise<z.output<S>>;
  function send(path: string, options?: RequestOptions): Promise<unknown>;
  async function send(
    path: string,
    {
      response = raw,
      invalid = 'Invalid server response',
      ...options
    }: Partial<Options> = {},
  ) {
    const body = await client.fetch(path, { ...options, method });
    const { data, error } = response.safeParse(body);
    if (error) throw new Error(invalid, { cause: error });
    return data;
  }

  return send;
}

export abstract class AbstractResource {
  protected readonly get;
  protected readonly post;
  protected readonly put;
  protected readonly delete;
  protected readonly patch;

  constructor(client: Client) {
    this.get = request(client, 'GET');
    this.post = request(client, 'POST');
    this.put = request(client, 'PUT');
    this.delete = request(client, 'DELETE');
    this.patch = request(client, 'PATCH');
  }

  protected follow<S extends z.ZodType>(
    next: string,
    limit: number,
    response: S,
  ) {
    const [path, search] = next.slice(origin.length).split('?');
    const query = new URLSearchParams(search);
    query.set('limit', String(limit));
    return this.get(`${path}?${query}`, { response });
  }
}
