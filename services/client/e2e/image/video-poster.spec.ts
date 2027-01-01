import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { Page } from '@playwright/test';

const clip = 'red.mp4';

const width = (page: Page, address: string): Promise<number> =>
  page.evaluate(async (source) => {
    const image = new Image();
    image.src = source;
    await image.decode();

    return image.naturalWidth;
  }, address);

test.describe('Poster of a video', { tag: '@sc-1026' }, () => {
  test('is an image that counts no view, while the video plays in ranges', async ({
    page,
    api,
    playwright,
    baseURL,
  }) => {
    const id = await api.content.uploadVideo(clip, { isPublic: true });
    const poster = `/media/${id}.webp?width=120`;
    const shared = `/media/public/${id}.webp`;

    const resized = await page.request.get(poster);
    expect(resized.status()).toBe(200);
    expect(resized.headers()['content-type']).toBe('image/webp');
    await page.goto('/history');
    expect(await width(page, poster)).toBe(120);

    const guest = await playwright.request.newContext({
      baseURL,
      storageState: { cookies: [], origins: [] },
    });

    for (let index = 0; index < 2; index++) {
      const response = await guest.get(shared);
      expect(response.status()).toBe(200);
      expect(response.headers()['content-type']).toBe('image/webp');
    }

    expect((await api.content.getMedia(id)).views, 'after the posters').toBe(0);

    const range = await page.request.get(`/media/${id}.mp4`, {
      headers: { Range: 'bytes=0-99' },
    });
    expect(range.status()).toBe(206);
    expect(range.headers()['content-type']).toBe('video/mp4');

    const played = await guest.get(`/media/public/${id}.mp4`);
    expect(played.status()).toBe(200);
    expect((await api.content.getMedia(id)).views, 'after a play').toBe(1);

    const original = await played.body();
    expect(range.headers()['content-range']).toBe(
      `bytes 0-99/${original.length}`,
    );
    expect(await range.body()).toEqual(original.subarray(0, 100));

    await guest.dispose();
  });
});
