import { expect, test } from '../fixtures/auth.fixture';
import type { ApiClient } from '../helpers/api';
import { createUniquePng } from '../helpers/uniqueImage';

const limits = { side: 256, burst: 20, rounds: 10 } as const;
const timing = { load: 10000 } as const;

const views = async (api: ApiClient, imageId: string): Promise<number> => {
  const { data } = await api.content.getMediaResponse(imageId);

  return (data as { views: number }).views;
};

test.describe('Image proxy route', () => {
  for (const segment of ['image', 'media'] as const) {
    test(
      `does not expose API JSON under /${segment}`,
      { tag: '@sc-1226' },
      async ({ page, api }) => {
        const imageId = await api.content.uploadImage();

        for (const path of ['..%2Fuser', imageId, `${imageId}/detail`]) {
          const response = await page.request.get(`/${segment}/${path}`);

          expect(response.status(), path).toBe(404);
          expect(
            response.headers()['access-control-allow-origin'],
          ).toBeUndefined();
        }
      },
    );
  }

  test('does not expose authenticated API JSON through path traversal', async ({
    page,
  }) => {
    const response = await page.request.get('/image/..%2Fuser');

    expect(response.status()).toBe(404);
    expect(response.headers()['access-control-allow-origin']).toBeUndefined();
  });

  test('does not expose image sub-resources under the image path', async ({
    page,
    api,
  }) => {
    const imageId = await api.content.uploadImage();

    const response = await page.request.get(`/image/${imageId}/detail`);

    expect(response.status()).toBe(404);
    expect(response.headers()['access-control-allow-origin']).toBeUndefined();
  });

  for (const segment of ['image', 'media'] as const) {
    test(
      `does not open a shared variant through encoded params under /${segment}`,
      { tag: ['@anonymous', '@sc-1231'] },
      async ({ page, api }) => {
        const imageId = await api.content.uploadImage({ isPublic: false });
        const share = await api.shares.createMediaShare(imageId, {
          width: '1',
        });
        await api.shares.publishShare(share.shareId);

        const shared = await page.request.get(share.shareUrl);
        expect(shared.status()).toBe(200);

        for (const suffix of [
          '%3Fwidth%3D1',
          '%253Fwidth%253D1',
          '%26width%3D1',
          '%23',
          '',
        ]) {
          const path = `/${segment}/${imageId}.png${suffix}`;
          const response = await page.request.get(path);

          expect(response.headers()['content-type'] ?? '', path).not.toMatch(
            /^image\//,
          );
          expect(
            (await page.request.get(`/api${path}`)).status(),
            `/api${path}`,
          ).toBe(404);
        }
      },
    );
  }

  test('serves an owned image with cross-origin access', async ({
    page,
    api,
  }) => {
    const imageId = await api.content.uploadImage();
    const detail = await api.content.getMediaDetail(imageId);

    const response = await page.request.get(`/image/${detail.fileName}`);

    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toMatch(/^image\//);
    expect(response.headers()['access-control-allow-origin']).toBe('*');
  });

  test('serves the same whole picture to many requests at once', async ({
    page,
    api,
  }) => {
    const { buffer, name } = createUniquePng(limits.side);
    const imageId = await api.content.uploadImage({
      file: new Blob([Uint8Array.from(buffer)], { type: 'image/png' }),
      fileName: name,
    });
    const { fileName } = await api.content.getMediaDetail(imageId);
    const load = async () => {
      const response = await page.request.get(`/media/${fileName}`, {
        timeout: timing.load,
      });
      expect(response.status()).toBe(200);

      return { response, body: await response.body() };
    };
    const { response, body: whole } = await load();
    expect(response.headers()['content-length']).toBe(String(whole.length));

    for (let round = 0; round < limits.rounds; round++) {
      const loads = await Promise.all(
        Array.from({ length: limits.burst }, load),
      );

      expect(loads.every(({ body }) => body.equals(whole))).toBe(true);
    }
  });

  for (const segment of ['image', 'media'] as const) {
    test(
      `passes byte ranges through /${segment}`,
      { tag: '@sc-1230' },
      async ({ page, api }) => {
        const imageId = await api.content.uploadImage();
        const { fileName } = await api.content.getMediaDetail(imageId);
        const path = `/${segment}/${fileName}`;

        const full = await page.request.get(path);
        const body = await full.body();
        const size = body.length;

        expect(full.status()).toBe(200);
        expect(full.headers()['accept-ranges']).toBe('bytes');
        expect(full.headers()['content-length']).toBe(String(size));

        const partial = await page.request.get(path, {
          headers: { Range: 'bytes=10-19' },
        });

        expect(partial.status()).toBe(206);
        expect(partial.headers()['content-range']).toBe(`bytes 10-19/${size}`);
        expect(partial.headers()['accept-ranges']).toBe('bytes');
        expect(partial.headers()['content-length']).toBe('10');
        expect(partial.headers()['content-type']).toMatch(/^image\//);
        expect(partial.headers()['access-control-allow-origin']).toBe('*');
        expect(await partial.body()).toEqual(body.subarray(10, 20));

        const conditional = await page.request.get(path, {
          headers: { Range: 'bytes=10-19', 'If-Range': '"validator"' },
        });

        expect(conditional.status()).toBe(200);
        expect(await conditional.body()).toEqual(body);

        const beyond = await page.request.get(path, {
          headers: { Range: `bytes=${size}-` },
        });

        expect(beyond.status()).toBe(416);
        expect(beyond.headers()['content-range']).toBe(`bytes */${size}`);
        expect(await beyond.body()).toHaveLength(0);
      },
    );
  }

  test(
    'answers HEAD with the headers of the full file and counts no view',
    { tag: '@sc-1230' },
    async ({ page, api, playwright, baseURL }) => {
      const imageId = await api.content.uploadImage({ isPublic: true });
      const { fileName } = await api.content.getMediaDetail(imageId);
      const path = `/media/${fileName}`;
      const full = await page.request.get(path);

      const head = await page.request.head(path);

      expect(head.status()).toBe(200);
      expect(await head.body()).toHaveLength(0);

      for (const name of ['content-length', 'content-type', 'accept-ranges']) {
        expect(head.headers()[name], name).toBe(full.headers()[name]);
      }

      const guest = await playwright.request.newContext({
        baseURL,
        storageState: { cookies: [], origins: [] },
      });
      const publicPath = `/media/public/${fileName}`;

      expect((await guest.head(publicPath)).status()).toBe(200);
      expect(await views(api, imageId)).toBe(0);

      expect((await guest.get(publicPath)).status()).toBe(200);
      expect(await views(api, imageId)).toBe(1);

      await guest.dispose();
    },
  );

  for (const { visibility, isPublic, path } of [
    { visibility: 'shared private', isPublic: false, path: '/media' },
    { visibility: 'shared private', isPublic: false, path: '/image' },
    { visibility: 'public', isPublic: true, path: '/media/public' },
    { visibility: 'public', isPublic: true, path: '/image/public' },
  ]) {
    test(
      `counts one view for one opening of a ${visibility} image under ${path}`,
      { tag: ['@anonymous', '@sc-1230'] },
      async ({ page, api }) => {
        const imageId = await api.content.uploadImage({ isPublic });
        await api.shares.publishMediaShare(imageId);
        const { fileName } = await api.content.getMediaDetail(imageId);
        const url = `${path}/${fileName}`;

        expect((await page.request.head(url)).status()).toBe(200);
        expect(await views(api, imageId), 'after HEAD').toBe(0);

        const later = await page.request.get(url, {
          headers: { Range: 'bytes=10-19' },
        });
        expect(later.status()).toBe(206);
        expect(await views(api, imageId), 'after a later range').toBe(0);

        expect((await page.request.get(url)).status()).toBe(200);
        expect(await views(api, imageId), 'after opening').toBe(1);

        const first = await page.request.get(url, {
          headers: { Range: 'bytes=0-9' },
        });
        expect(first.status()).toBe(206);
        expect(await views(api, imageId), 'after a range from 0').toBe(2);
      },
    );
  }

  test('serves a collection item through its collection-scoped url', async ({
    page,
    api,
  }) => {
    const imageId = await api.content.uploadImage();
    const collectionId = await api.content.createCollection({
      name: `Media proxy ${Date.now()}`,
    });
    await api.content.addMediaToCollection(collectionId, imageId);

    const [item] = await api.content.getCollectionItems(collectionId);

    expect(item.url).toMatch(
      new RegExp(
        `^(/api)?/media/collection/${collectionId}/items/${imageId}\\.`,
      ),
    );

    const response = await page.request.get(item.url!.replace(/^\/api/, ''));

    expect(response.status()).toBe(200);
    expect(response.headers()['content-type']).toMatch(/^image\//);
    expect(response.headers()['access-control-allow-origin']).toBe('*');
  });
});
