import { expect, test } from '@e2e/fixtures/auth.fixture';

const clip = 'red.mp4';

test(
  'a collection of videos has a cover',
  { tag: '@sc-1026' },
  async ({ page, api }) => {
    const collection = await api.content.createCollection({
      name: `Videos ${Date.now()}`,
    });

    for (let index = 0; index < 2; index++) {
      const id = await api.content.uploadVideo(clip);
      await api.content.addImageToCollection(collection, id);
    }

    const cover = await page.request.get(
      `/api/collections/${collection}/cover`,
    );

    expect(cover.status()).toBe(200);
    expect(cover.headers()['content-type']).toMatch(/^image\//);
    expect((await cover.body()).length).toBeGreaterThan(0);
  },
);
