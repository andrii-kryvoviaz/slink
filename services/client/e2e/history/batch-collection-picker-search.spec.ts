import type { Browser, BrowserContext, Locator, Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { FILLER_PATTERN, seedCollectionsAhead } from '../helpers/collections';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { beforeMount, inert, live } from '../helpers/ssr';
import { CollectionsPage } from '../pages/CollectionsPage';
import { HistoryPage } from '../pages/HistoryPage';

const TARGET_COLLECTION = 'Harbor Archive';

type Scene = {
  page: Page;
  historyPage: HistoryPage;
  imageId: string;
};

const waitForReassign = (page: Page) =>
  page.waitForResponse(
    (response) =>
      response.url().includes('/api/images/batch') &&
      response.request().method() === 'PUT',
  );

const collectionItemIds = async (api: ApiClient, collectionId: string) =>
  (await api.content.getCollectionItems(collectionId)).map(
    (item) => item.itemId,
  );

test.describe('History collection picker search', { tag: '@sc-1000' }, () => {
  let context: BrowserContext | undefined;
  let account: Account;
  let api: ApiClient;
  let targetId: string;
  let olderId: string;

  test.beforeAll(async () => {
    account = unique('colsrch');
    api = await provisionUser(account);
    ({ targetId, olderId } = await seedCollectionsAhead(
      api,
      TARGET_COLLECTION,
    ));
  });

  const openScene = async (browser: Browser): Promise<Scene> => {
    const imageId = await api.content.uploadImage();

    context = await signInContext(browser, account);
    const page = await context.newPage();
    const historyPage = new HistoryPage(page);

    return { page, historyPage, imageId };
  };

  test.afterEach(async () => {
    await context?.close();
    context = undefined;
  });

  const batch = async (browser: Browser) => {
    const scene = await openScene(browser);
    const { historyPage, imageId } = scene;
    await historyPage.useGridView();
    await historyPage.goto();
    await expect
      .poll(async () => (await historyPage.visibleImageIds())[0])
      .toBe(imageId);
    await historyPage.selectImages(1);
    await expect(historyPage.actionBar).toBeVisible();
    await historyPage.openCollectionPicker();
    return scene;
  };

  test('reports a failed collection list instead of a failed creation', async ({
    browser,
  }) => {
    const scene = await openScene(browser);
    const { page, historyPage, imageId } = scene;
    await page.route(
      (url) => url.pathname === '/api/collections',
      (route) => {
        if (route.request().method() !== 'GET') return route.continue();
        return route.fulfill({
          status: 500,
          json: { message: 'Collections unavailable' },
        });
      },
    );
    await historyPage.useGridView();
    await historyPage.goto();
    await expect
      .poll(async () => (await historyPage.visibleImageIds())[0])
      .toBe(imageId);
    await historyPage.selectImages(1);
    await historyPage.openCollectionPicker();
    await expect(historyPage.collectionPicker.getByRole('alert')).toHaveText(
      'Failed to load collections',
    );
  });

  test('returns to the batch picker with the new collection available to apply', async ({
    browser,
  }) => {
    const { page, historyPage, imageId } = await batch(browser);
    const name = `Batch ${Date.now()}`;
    const id = await new CollectionsPage(page).createIn(
      historyPage.collectionPicker,
      name,
    );
    const row = historyPage.collectionPickerItem(name);
    await expect(row).toHaveAttribute('aria-pressed', 'false');
    await row.click();
    const reassign = waitForReassign(page);
    await historyPage.applyCollectionPicker();
    expect((await reassign).ok()).toBe(true);
    expect(await collectionItemIds(api, id)).toContain(imageId);
  });

  test('keeps staged searched collections through the create dialog detour', async ({
    browser,
  }) => {
    const { page, historyPage, imageId } = await batch(browser);
    await historyPage.searchCollectionPicker(TARGET_COLLECTION);
    const target = historyPage.collectionPickerItem(TARGET_COLLECTION);
    await expect(target).toHaveAttribute('aria-pressed', 'false');
    await target.click();
    await expect(target).toHaveAttribute('aria-pressed', 'true');

    await historyPage.searchCollectionPicker('');
    await expect(
      historyPage.collectionPicker
        .getByRole('button', { name: FILLER_PATTERN })
        .first(),
    ).toBeVisible();
    const name = `Staged ${Date.now()}`;
    const id = await new CollectionsPage(page).createIn(
      historyPage.collectionPicker,
      name,
    );
    const created = historyPage.collectionPickerItem(name);
    await expect(created).toHaveAttribute('aria-pressed', 'false');
    await created.click();

    await historyPage.searchCollectionPicker(TARGET_COLLECTION);
    await expect(target).toHaveAttribute('aria-pressed', 'true');
    await expect(historyPage.collectionPickerApplyButton).toBeEnabled();
    const reassign = waitForReassign(page);
    await historyPage.applyCollectionPicker();
    expect((await reassign).ok()).toBe(true);
    expect(await collectionItemIds(api, targetId)).toContain(imageId);
    expect(await collectionItemIds(api, id)).toContain(imageId);
  });

  test('adds the selected image to a collection found past the first fifty', async ({
    browser,
  }) => {
    const { page, historyPage, imageId } = await batch(browser);
    await expect(
      historyPage.collectionPicker
        .getByRole('button', { name: FILLER_PATTERN })
        .first(),
    ).toBeVisible();
    await expect(
      historyPage.collectionPickerItem(TARGET_COLLECTION),
    ).toHaveCount(0);

    await historyPage.searchCollectionPicker(TARGET_COLLECTION);

    const row = historyPage.collectionPickerItem(TARGET_COLLECTION);
    await expect(row).toBeVisible();
    await expect(row).toHaveAttribute('aria-pressed', 'false');
    await expect(
      historyPage.collectionPicker.getByText('No matches found'),
    ).toHaveCount(0);

    await row.click();

    const reassign = waitForReassign(page);
    await historyPage.applyCollectionPicker();
    expect((await reassign).ok()).toBe(true);

    expect(await collectionItemIds(api, targetId)).toContain(imageId);
  });

  test('keeps failed batch reassignment picks open and retryable after HTTP success', async ({
    browser,
  }) => {
    const { page, historyPage, imageId } = await batch(browser);
    await historyPage.searchCollectionPicker(TARGET_COLLECTION);
    const row = historyPage.collectionPickerItem(TARGET_COLLECTION);
    await row.click();
    let failed = false;
    await page.route('**/api/images/batch', async (route) => {
      if (route.request().method() !== 'PUT' || failed) {
        await route.continue();
        return;
      }
      failed = true;
      await route.fulfill({
        json: {
          processed: [],
          failed: [{ id: imageId, reason: 'Retry this image' }],
        },
      });
    });

    const response = waitForReassign(page);
    await historyPage.collectionPickerApplyButton.click();
    const rejected = await response;
    expect(rejected.ok()).toBe(true);
    await rejected.finished();
    await expect(historyPage.collectionPicker).toBeVisible();
    await expect(row).toHaveAttribute('aria-pressed', 'true');
    await expect(historyPage.collectionPickerApplyButton).toBeEnabled();
    await expect(historyPage.actionBar).toBeVisible();
    expect(await collectionItemIds(api, targetId)).not.toContain(imageId);

    const retry = waitForReassign(page);
    await historyPage.collectionPickerApplyButton.click();
    expect((await retry).ok()).toBe(true);
    await expect(historyPage.collectionPicker).toBeHidden();
    expect(await collectionItemIds(api, targetId)).toContain(imageId);
  });

  test('lists every collection of the image in the history row after adding a searched one from the row menu', async ({
    browser,
  }) => {
    const { page, historyPage, imageId } = await openScene(browser);
    await api.content.addImageToCollection(olderId, imageId);

    await historyPage.useTableView();
    const tableRow = historyPage.tableRowFor(imageId);
    const actions = tableRow.getByRole('button', { name: 'Image actions' });
    await beforeMount(page, '/history', async () => {
      await tableRow.hover();
      await inert(page, actions);
    });
    await live(page, actions);
    await expect(
      historyPage.collectionBadgeIn(tableRow, olderId),
    ).toBeVisible();

    await historyPage.searchRowCollections(imageId, TARGET_COLLECTION);

    const row = historyPage.collectionPickerItem(TARGET_COLLECTION);
    await expect(row).toBeVisible();
    await expect(row).toHaveAttribute('aria-pressed', 'false');

    await row.click();

    await expect
      .poll(() => collectionItemIds(api, targetId), { timeout: 15000 })
      .toContain(imageId);
    await expect(
      historyPage.collectionBadgeIn(tableRow, targetId),
    ).toBeVisible();
    await expect(
      historyPage.collectionBadgeIn(tableRow, olderId),
    ).toBeVisible();
    await expect(tableRow.locator('a[href^="/collection/"]')).toHaveCount(2);
  });

  test('keeps partially failed batch reassignment picks retryable', async ({
    browser,
  }) => {
    const { page, historyPage, imageId } = await openScene(browser);
    const other = await api.content.uploadImage();
    await historyPage.useGridView();
    await historyPage.goto();
    await expect(historyPage.cardFor(other)).toBeVisible();
    await expect(historyPage.cardFor(imageId)).toBeVisible();
    await historyPage.selectImages(2);
    await historyPage.searchCollectionPicker(TARGET_COLLECTION);
    const row = historyPage.collectionPickerItem(TARGET_COLLECTION);
    await row.click();
    let failed = false;
    await page.route('**/api/images/batch', async (route) => {
      if (route.request().method() !== 'PUT' || failed) {
        await route.continue();
        return;
      }
      failed = true;
      await api.content.addImageToCollection(targetId, imageId);
      await route.fulfill({
        json: {
          processed: [imageId],
          failed: [{ id: other, reason: 'Retry this image' }],
        },
      });
    });

    const response = waitForReassign(page);
    await historyPage.collectionPickerApplyButton.click();
    await (await response).finished();
    await expect(historyPage.collectionPicker).toBeVisible();
    await expect(row).toHaveAttribute('aria-pressed', 'true');
    await expect(historyPage.collectionPickerApplyButton).toBeEnabled();
    const saved = await collectionItemIds(api, targetId);
    expect(saved).toContain(imageId);
    expect(saved).not.toContain(other);

    const retry = waitForReassign(page);
    await historyPage.collectionPickerApplyButton.click();
    const retried = await retry;
    expect(retried.ok()).toBe(true);
    expect(retried.request().postData()).toContain(other);
    expect(retried.request().postData()).not.toContain(imageId);
    await expect(historyPage.collectionPicker).toBeHidden();
    const items = await collectionItemIds(api, targetId);
    expect(items).toContain(imageId);
    expect(items).toContain(other);
  });

  test('insets the batch collection and tag panels from the popover edges', async ({
    browser,
  }) => {
    const { page, historyPage } = await batch(browser);
    const inset = 12;

    const smallestInset = async (
      panel: Locator,
      heading: RegExp,
      apply: Locator,
    ) => {
      const box = await panel.boundingBox();
      const title = await panel
        .getByRole('heading', { name: heading })
        .boundingBox();
      const button = await apply.boundingBox();
      if (!box || !title || !button) return Number.NEGATIVE_INFINITY;
      return Math.min(
        title.x - box.x,
        title.y - box.y,
        box.x + box.width - (button.x + button.width),
        box.y + box.height - (button.y + button.height),
      );
    };

    const expectInset = async (
      panel: Locator,
      heading: RegExp,
      apply: Locator,
    ) => {
      await expect(apply).toBeVisible();
      await expect
        .poll(() => smallestInset(panel, heading, apply))
        .toBeGreaterThanOrEqual(inset);
    };

    await expectInset(
      historyPage.collectionPicker,
      /Add to Collection/,
      historyPage.collectionPickerApplyButton,
    );
    await page.keyboard.press('Escape');
    await expect(historyPage.collectionPicker).toBeHidden();

    await historyPage.searchTagPicker('');
    await expectInset(
      historyPage.tagPicker,
      /Assign Tags/,
      historyPage.tagPickerApplyButton,
    );
  });
});
