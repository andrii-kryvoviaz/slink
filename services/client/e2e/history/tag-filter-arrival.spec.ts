import { expect, test } from '../fixtures/auth.fixture';
import { captureListingRequests } from '../helpers/listingRequests';
import { initial } from '../helpers/ssr';

test.describe('History tag filter arrival', () => {
  test('keeps all owned tag filters without reloading when one label is unavailable', async ({
    page,
    historyPage,
    api,
    actor,
  }) => {
    const owner = await actor('owner');
    const other = await owner.content.createTag('Other');
    const first = await api.content.createTag(`First${Date.now()}`);
    const second = await api.content.createTag(`Second${Date.now()}`);
    const both = await api.content.uploadImage();
    const single = await api.content.uploadImage();
    await api.content.tagImage(both, first);
    await api.content.tagImage(both, second);
    await api.content.tagImage(single, first);
    await historyPage.useGridView();
    const listings = captureListingRequests(page, '/api/images/history');
    const main = await initial(
      page,
      `/history?tagIds=${first},${other},${second}&requireAllTags=true`,
    );
    expect(main).toContain(`href="/info/${both}"`);
    expect(main).not.toContain(single);
    await page.waitForLoadState('networkidle');
    await expect(historyPage.cardFor(both)).toBeVisible();
    await expect(historyPage.cardFor(single)).toHaveCount(0);
    expect(listings).toEqual([]);
  });

  test('a tag filter arrival loads the history feed exactly once', async ({
    page,
    historyPage,
    api,
  }) => {
    const taggedId = await api.content.uploadImage();
    const untaggedId = await api.content.uploadImage();
    const tagId = await api.content.createTag(`arrivaltag${Date.now()}`);
    await api.content.tagImage(taggedId, tagId);

    await historyPage.useGridView();

    const listings = captureListingRequests(page, '/api/images/history');
    const main = await initial(page, `/history?tagIds=${tagId}`);

    expect(main).toContain(`href="/info/${taggedId}"`);
    expect(main).not.toContain(untaggedId);
    await expect(historyPage.cardFor(taggedId)).toBeVisible();
    await expect(historyPage.cardFor(untaggedId)).toHaveCount(0);

    expect(listings).toEqual([]);
    const origin = await page.evaluate(() => performance.timeOrigin);
    await page.locator('a[href="/history"]:visible').first().click();
    await expect(page).toHaveURL(/\/history$/);
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
    await expect(historyPage.cardFor(untaggedId)).toBeVisible();
    await expect(historyPage.cardFor(taggedId)).toBeVisible();
  });

  test('a blank tag filter arrival loads the unfiltered history feed exactly once', async ({
    page,
    historyPage,
    api,
    actor,
  }) => {
    const imageId = await api.content.uploadImage();
    const owner = await actor('owner');
    const other = await owner.content.uploadImage({ isPublic: false });

    await historyPage.useGridView();

    const listings = captureListingRequests(page, '/api/images/history');
    const main = await initial(page, '/history?tagIds=');

    expect(main).toContain(`href="/info/${imageId}"`);
    expect(main).not.toContain(other);
    await expect(historyPage.cardFor(imageId)).toBeVisible();
    await expect(historyPage.cardFor(other)).toHaveCount(0);

    expect(listings).toEqual([]);
  });
});
