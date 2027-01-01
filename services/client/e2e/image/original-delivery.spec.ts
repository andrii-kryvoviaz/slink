import { createHash } from 'node:crypto';
import { type ClientRequest, type IncomingMessage, get } from 'node:http';

import { expect, test } from '../fixtures/auth.fixture';
import type { ApiClient } from '../helpers/api';
import { container } from '../helpers/container';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';
const ORIGINALS = '/app/slink/images';
const UNKNOWN = '11111111-2222-4333-8444-555555555555';
const STRONG = /^"[^"]+"$/;

const sizes = {
  small: 5_000,
  broken: 9 * 1024 * 1024,
  changed: 3_000_000,
  stalled: 64 * 1024 * 1024,
} as const;
const timing = { open: 15_000, health: 2_000 } as const;

const caching = {
  original: 'immutable, max-age=31536000, private',
  capped: 'max-age=0, must-revalidate, no-cache, private',
  refused: 'no-cache, private',
} as const;

type Answer = { status: number; headers: Headers; body: Buffer };

async function ask(
  path: string,
  {
    token,
    method = 'GET',
    headers = {},
  }: {
    token?: string;
    method?: 'GET' | 'HEAD';
    headers?: Record<string, string>;
  } = {},
): Promise<Answer> {
  const authorization: Record<string, string> = {};
  if (token) authorization.Authorization = `Bearer ${token}`;

  const response = await fetch(`${API_URL}${path}`, {
    method,
    headers: { ...authorization, ...headers },
  });

  return {
    status: response.status,
    headers: response.headers,
    body: Buffer.from(await response.arrayBuffer()),
  };
}

const digest = (body: Buffer) =>
  createHash('sha256').update(body).digest('hex');

function rewrite(fileName: string, size: number): string {
  const path = `${ORIGINALS}/${fileName}`;
  container('sh', '-c', `head -c ${size} /dev/urandom > ${path}`);

  return container('sha256sum', path).split(' ')[0];
}

async function upload(api: ApiClient, isPublic = false) {
  const id = await api.content.uploadImage({ isPublic });
  const { fileName } = await api.content.getMediaDetail(id);

  return { id, fileName };
}

function expectNoServerPath({ headers, body }: Answer, message: string) {
  const names = [...headers.keys()];
  const values = [...headers.values()].join('\n');

  expect(
    names.filter((name) => name.startsWith('x-accel')),
    message,
  ).toEqual([]);
  expect(values, message).not.toContain('/app/');
  expect(body.includes('/app/'), message).toBe(false);
  expect(body.includes('\\/app\\/'), message).toBe(false);
}

test.describe('Original delivery', { tag: '@sc-1690' }, () => {
  test.describe.configure({ mode: 'default' });

  test('answers every kind of request on every content route', async ({
    api,
  }) => {
    const original = await upload(api);
    const stored = rewrite(original.fileName, sizes.small);
    const capped = await upload(api, true);
    const collectionId = await api.content.createCollection({
      name: `Delivery ${Date.now()}`,
    });
    await api.content.addMediaToCollection(collectionId, capped.id);

    const routes = [
      { path: original.fileName, cache: caching.original, stored },
      { path: `public/${capped.fileName}`, cache: caching.capped },
      {
        path: `collection/${collectionId}/items/${capped.fileName}`,
        cache: caching.capped,
      },
    ];

    for (const { path, cache, stored } of routes) {
      for (const prefix of ['media', 'image']) {
        const url = `/api/${prefix}/${path}`;
        const request = async (
          headers: Record<string, string> = {},
          method: 'GET' | 'HEAD' = 'GET',
        ) => {
          const answer = await ask(url, { token: api.token, method, headers });
          const message = `${method} ${url} ${JSON.stringify(headers)}`;

          expectNoServerPath(answer, message);
          expect(answer.headers.has('last-modified'), message).toBe(false);

          return { ...answer, message };
        };

        const full = await request();
        const size = full.body.length;
        const etag = full.headers.get('etag');

        expect(full.status, url).toBe(200);
        expect(size, url).toBeGreaterThan(200);

        if (stored) {
          expect(digest(full.body), url).toBe(stored);
          expect(etag, url).toMatch(STRONG);
        } else {
          expect(etag, url).toBeNull();
        }

        const expectHeaders = (
          { headers, message }: Awaited<ReturnType<typeof request>>,
          length: number,
          range: string | null,
        ) => {
          expect(headers.get('content-length'), message).toBe(String(length));
          expect(headers.get('content-range'), message).toBe(range);
          expect(headers.get('content-type'), message).toBe('image/png');
          expect(headers.get('accept-ranges'), message).toBe('bytes');
          expect(headers.get('cache-control'), message).toBe(cache);
          expect(headers.get('etag'), message).toBe(etag);
        };

        expectHeaders(full, size, null);

        for (const { range, start, end } of [
          { range: 'bytes=100-199', start: 100, end: 199 },
          { range: 'bytes=100-', start: 100, end: size - 1 },
          { range: 'bytes=-100', start: size - 100, end: size - 1 },
        ]) {
          const slice = await request({ Range: range });

          expect(slice.status, slice.message).toBe(206);
          expectHeaders(
            slice,
            end - start + 1,
            `bytes ${start}-${end}/${size}`,
          );
          expect(
            slice.body.equals(full.body.subarray(start, end + 1)),
            slice.message,
          ).toBe(true);
        }

        for (const range of [`bytes=${size}-`, 'bytes=-0']) {
          const { status, headers, body, message } = await request({
            Range: range,
          });

          expect(status, message).toBe(416);
          expect(headers.get('content-range'), message).toBe(`bytes */${size}`);
          expect(headers.get('accept-ranges'), message).toBe('bytes');
          expect(headers.get('cache-control'), message).toBe(caching.refused);
          expect(body, message).toHaveLength(0);
        }

        const moment = new Date(0).toUTCString();

        for (const ignored of [
          { Range: 'bytes=abc' },
          { Range: 'bytes=5-2' },
          { Range: 'bytes=-' },
          { Range: 'bytes=0-1,5-6' },
          { Range: 'items=0-1' },
          { 'If-None-Match': etag ?? '*' },
          { 'If-Modified-Since': new Date().toUTCString() },
          { 'If-Match': '"other"' },
          { 'If-Unmodified-Since': moment },
        ] as Record<string, string>[]) {
          const whole = await request(ignored);

          expect(whole.status, whole.message).toBe(200);
          expectHeaders(whole, size, null);
          expect(whole.body.equals(full.body), whole.message).toBe(true);
        }

        for (const headers of [{}, { Range: 'bytes=0-99' }] as Record<
          string,
          string
        >[]) {
          const head = await request(headers, 'HEAD');

          expect(head.status, head.message).toBe(200);
          expectHeaders(head, size, null);
          expect(head.body, head.message).toHaveLength(0);
        }
      }
    }
  });

  test('gives nothing of an original to a visitor without access', async ({
    api,
    actor,
  }) => {
    const { id, fileName } = await upload(api);
    rewrite(fileName, sizes.small);
    await api.shares.createMediaShare(id);
    const collectionId = await api.content.createCollection({
      name: `Closed ${Date.now()}`,
    });
    await api.content.addMediaToCollection(collectionId, id);
    const nonOwner = await actor('delivery');

    const owned = await ask(`/api/media/${fileName}`, { token: api.token });
    const etag = owned.headers.get('etag') ?? '';
    const start = owned.body.subarray(0, 16);

    expect(owned.status).toBe(200);
    expect(etag).toMatch(STRONG);

    const internal = `${ORIGINALS}/${fileName}`;
    const redirect = { 'X-Accel-Redirect': internal };
    const requests: Record<string, string>[] = [
      {},
      { Range: 'bytes=0-99' },
      { Range: 'bytes=0-99', 'If-Range': etag },
      redirect,
    ];

    for (const token of [nonOwner.token, undefined]) {
      for (const path of [
        `/api/media/${fileName}`,
        `/api/image/${fileName}`,
        `/api/media/public/${fileName}`,
        `/api/media/collection/${collectionId}/items/${fileName}`,
        `/api/media/${UNKNOWN}.png`,
      ]) {
        for (const headers of requests) {
          for (const method of ['GET', 'HEAD'] as const) {
            const answer = await ask(path, { token, method, headers });
            const message = `${method} ${path} ${JSON.stringify(headers)}`;

            expect(answer.status, message).toBe(404);
            expect(answer.body.includes(start), message).toBe(false);
            expect(answer.headers.has('etag'), message).toBe(false);
            expectNoServerPath(answer, message);
          }
        }
      }
    }

    for (const token of [api.token, undefined]) {
      for (const path of [internal, `/slink/images/${fileName}`]) {
        for (const headers of [{}, redirect] as Record<string, string>[]) {
          const answer = await ask(path, { token, headers });

          expect(answer.status, path).toBe(404);
          expect(answer.body.includes(start), path).toBe(false);
        }
      }
    }

    container('rm', internal);

    for (const headers of requests) {
      const answer = await ask(`/api/media/${fileName}`, {
        token: api.token,
        headers,
      });

      expect(answer.status, 'missing file').toBe(404);
      expectNoServerPath(answer, 'missing file');
    }
  });

  test('resumes a broken download until the file changes', async ({
    page,
    api,
  }) => {
    const { fileName } = await upload(api);
    const before = rewrite(fileName, sizes.broken);
    const path = `/api/media/${fileName}`;
    const full = await ask(path, { token: api.token });
    const etag = full.headers.get('etag') ?? '';

    expect(digest(full.body)).toBe(before);
    expect(etag).toMatch(STRONG);

    const received = 4096;
    const resume = { Range: `bytes=${received}-`, 'If-Range': etag };
    const rest = await ask(path, { token: api.token, headers: resume });

    expect(rest.status).toBe(206);
    expect(rest.headers.get('etag')).toBe(etag);
    expect(rest.headers.get('content-range')).toBe(
      `bytes ${received}-${sizes.broken - 1}/${sizes.broken}`,
    );
    expect(
      digest(Buffer.concat([full.body.subarray(0, received), rest.body])),
    ).toBe(before);

    const proxied = await page.request.get(`/media/${fileName}`, {
      headers: { Range: 'bytes=10-19', 'If-Range': etag },
    });

    expect(proxied.status()).toBe(206);
    expect(proxied.headers()['etag']).toBe(etag);
    expect(await proxied.body()).toEqual(full.body.subarray(10, 20));

    const after = rewrite(fileName, sizes.changed);
    const restarted = await ask(path, { token: api.token, headers: resume });
    const current = restarted.headers.get('etag') ?? '';

    expect(restarted.status).toBe(200);
    expect(digest(restarted.body)).toBe(after);
    expect(current).toMatch(STRONG);
    expect(current).not.toBe(etag);

    for (const validator of [
      '"validator"',
      `W/${current}`,
      new Date().toUTCString(),
    ]) {
      const answer = await ask(path, {
        token: api.token,
        headers: { Range: 'bytes=10-19', 'If-Range': validator },
      });

      expect(answer.status, validator).toBe(200);
      expect(answer.headers.get('etag'), validator).toBe(current);
      expect(digest(answer.body), validator).toBe(after);
    }
  });

  test('keeps answering while more downloads are stalled than PHP has processes', async ({
    api,
  }) => {
    const { fileName } = await upload(api);
    container(
      'truncate',
      '-s',
      String(sizes.stalled),
      `${ORIGINALS}/${fileName}`,
    );

    const count = 2 * Math.max(Number(container('nproc')), 8) + 1;
    const opened: IncomingMessage[] = [];
    const requests: ClientRequest[] = [];

    try {
      for (let index = 0; index < count; index++) {
        const request = get(
          `${API_URL}/api/media/${fileName}`,
          { agent: false, headers: { Authorization: `Bearer ${api.token}` } },
          (response) => {
            response.on('error', () => {});
            opened.push(response);
          },
        );
        request.on('error', () => {});
        requests.push(request);
      }

      await expect
        .poll(() => opened.length, { timeout: timing.open })
        .toBe(count);
      expect(opened.every(({ statusCode }) => statusCode === 200)).toBe(true);

      const health = await fetch(`${API_URL}/api/health`, {
        signal: AbortSignal.timeout(timing.health),
      });

      expect(health.status).toBe(200);
      expect(opened.some(({ complete }) => complete)).toBe(false);
    } finally {
      for (const request of requests) request.destroy();
    }
  });
});
