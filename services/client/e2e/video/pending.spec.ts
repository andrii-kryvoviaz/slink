import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { live } from '@e2e/helpers/ssr';
import { MediaFeedPage, openers } from '@e2e/pages/MediaFeedPage';

test.describe('Links to a video without a poster', { tag: '@sc-2348' }, () => {
  test('offers no preview image to a crawler', async ({
    playwright,
    baseURL,
  }) => {
    const owner = await provisionUser(unique('crawled'));
    const id = await owner.content.uploadSample('frameless.mp4');
    const share = await owner.shares.publishMediaShare(id);
    const guest = await playwright.request.newContext({
      baseURL,
      storageState: { cookies: [], origins: [] },
    });

    const response = await guest.get(new URL(share.shareUrl).pathname);
    const html = await response.text();

    expect(response.status()).toBe(200);
    expect(html).toContain('og:video');
    expect(html).not.toContain('og:image');
    expect(html).not.toContain(`${id}.webp`);

    await guest.dispose();
  });

  test('is not preloaded beside the open item of the viewer', async ({
    signIn,
  }) => {
    const account = unique('neighbour');
    const owner = await provisionUser(account);
    const video = await owner.content.uploadSample('frameless.mp4');
    const image = await owner.content.uploadImage();
    const collection = await owner.content.createCollection({
      name: `Neighbours ${Date.now()}`,
    });
    await owner.content.addMediaToCollection(collection, video);
    await owner.content.addMediaToCollection(collection, image);
    const page = await signIn(account);
    const feed = new MediaFeedPage(page);

    await page.goto(`/collection/${collection}`);
    const opener = openers(feed.cardFor(image));
    await live(page, opener);
    await opener.press('Enter');
    await expect(feed.viewer).toBeVisible();

    await expect(
      page.locator(`link[rel="preload"][href*="${video}"]`),
    ).toHaveCount(0);
  });
});
