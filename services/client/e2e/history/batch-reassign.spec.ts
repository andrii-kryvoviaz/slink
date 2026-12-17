import type { BrowserContext, Page, Route } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { HistoryPage } from '../pages/HistoryPage';

const PAGE_SIZE = 12;
const TOTAL_UPLOADS = 18;

const seedUploads = async (api: ApiClient, prefix: string) => {
  for (let index = 1; index <= TOTAL_UPLOADS; index++) {
    const name = `${prefix}-${String(index).padStart(2, '0')}.png`;
    await api.content.uploadImage({ fileName: name });
  }
};

const waitForReassign = (page: Page) =>
  page.waitForResponse(
    (response) =>
      response.url().includes('/api/images/batch') &&
      response.request().method() === 'PUT',
  );

test.describe('History batch reassign on a table page', () => {
  test.describe.configure({ mode: 'serial' });

  let context: BrowserContext;
  let page: Page;
  let historyPage: HistoryPage;
  let api: ApiClient;

  test.beforeAll(async ({ browser }) => {
    const account = unique('rsntbl');
    api = await provisionUser(account);
    await seedUploads(api, 'rsntbl');

    context = await signInContext(browser, account);
    page = await context.newPage();
    historyPage = new HistoryPage(page);
    await historyPage.useTableView();
  });

  test.afterAll(async () => {
    await context?.close();
  });

  test('reassigning collections keeps the current table page', async () => {
    const collectionName = `Reassign Collection ${Date.now()}`;
    const collectionId = await api.content.createCollection({
      name: collectionName,
    });

    await historyPage.goto();
    await historyPage.tableRows
      .locator('a[href^="/info/"]')
      .first()
      .waitFor({ state: 'visible' });
    await expect(historyPage.tableRows).toHaveCount(PAGE_SIZE);

    await historyPage.goToNextTablePage();
    expect(await historyPage.tableCurrentPageNumber()).toBe(2);

    const idsOnPage = await historyPage.visibleTableImageIds();
    const selected = idsOnPage.slice(0, 3);

    await historyPage.selectTableRows(selected);
    await expect(historyPage.actionBar).toBeVisible();

    const reassign = waitForReassign(page);
    await historyPage.reassignCollection(collectionName);
    const response = await reassign;
    expect(response.ok()).toBe(true);

    expect(await historyPage.tableCurrentPageNumber()).toBe(2);

    const stillVisible = await historyPage.visibleTableImageIds();
    for (const id of selected) {
      expect(stillVisible).toContain(id);
      await expect(
        historyPage.collectionBadgeIn(
          historyPage.tableRowFor(id),
          collectionId,
        ),
      ).toBeVisible();
    }

    const itemIds = (await api.content.getCollectionItems(collectionId)).map(
      (item) => item.itemId,
    );
    for (const id of selected) {
      expect(itemIds).toContain(id);
    }
  });

  test('reassigning tags keeps the current table page', async () => {
    const tagName = `reassigntag${Date.now()}`;
    const tagId = await api.content.createTag(tagName);

    await historyPage.goto();
    await historyPage.tableRows
      .locator('a[href^="/info/"]')
      .first()
      .waitFor({ state: 'visible' });
    await expect(historyPage.tableRows).toHaveCount(PAGE_SIZE);

    await historyPage.goToNextTablePage();
    expect(await historyPage.tableCurrentPageNumber()).toBe(2);

    const idsOnPage = await historyPage.visibleTableImageIds();
    const selected = idsOnPage.slice(0, 3);

    await historyPage.selectTableRows(selected);
    await expect(historyPage.actionBar).toBeVisible();

    const reassign = waitForReassign(page);
    await historyPage.reassignTag(tagName);
    const response = await reassign;
    expect(response.ok()).toBe(true);

    expect(await historyPage.tableCurrentPageNumber()).toBe(2);

    const stillVisible = await historyPage.visibleTableImageIds();
    for (const id of selected) {
      expect(stillVisible).toContain(id);
      await expect(
        historyPage.tagBadgeIn(historyPage.tableRowFor(id), tagName),
      ).toBeVisible();
    }

    for (const id of selected) {
      expect(await api.content.getImageTagIds(id)).toContain(tagId);
    }
  });
});

test.describe('History batch reassign deduplicates an already-applied tag', () => {
  test.describe.configure({ mode: 'serial' });

  let context: BrowserContext;
  let page: Page;
  let historyPage: HistoryPage;
  let api: ApiClient;
  const pageErrors: Error[] = [];

  let imageIds: string[];
  let preTaggedId: string;
  let tagName: string;
  let tagId: string;

  test.beforeAll(async ({ browser }) => {
    const account = unique('rdup');
    api = await provisionUser(account);

    imageIds = [];
    for (let index = 1; index <= 3; index++) {
      imageIds.push(
        await api.content.uploadImage({ fileName: `rdup-${index}.png` }),
      );
    }
    preTaggedId = imageIds[0];

    tagName = `rduptag${Date.now()}`;
    tagId = await api.content.createTag(tagName);
    await api.content.tagImage(preTaggedId, tagId);
    expect(await api.content.getImageTagIds(preTaggedId)).toContain(tagId);

    context = await signInContext(browser, account);
    page = await context.newPage();
    page.on('pageerror', (error) => pageErrors.push(error));
    historyPage = new HistoryPage(page);
    await historyPage.useGridView();
  });

  test.afterAll(async () => {
    await context?.close();
  });

  test('re-applying a tag to a partially tagged selection keeps a single badge and a live UI', async () => {
    await historyPage.goto();
    await expect(historyPage.gridCards).toHaveCount(3);

    await historyPage.selectImages(3);
    await expect(historyPage.actionBar).toBeVisible();

    const reassign = waitForReassign(page);
    await historyPage.reassignTag(tagName);
    const response = await reassign;
    expect(response.ok()).toBe(true);

    expect(pageErrors).toEqual([]);

    await expect(
      historyPage.tagBadgeIn(historyPage.cardFor(preTaggedId), tagName),
    ).toHaveCount(1);

    await expect(historyPage.actionBar).toBeHidden();

    await historyPage.selectImages(1);
    await expect(historyPage.actionBar).toBeVisible();

    expect(await api.content.getImageTagIds(preTaggedId)).toEqual([tagId]);
  });
});

test.describe('History batch reassign in accumulating grid view', () => {
  test.describe.configure({ mode: 'serial' });

  let context: BrowserContext;
  let page: Page;
  let historyPage: HistoryPage;
  let api: ApiClient;

  test.beforeAll(async ({ browser }) => {
    const account = unique('rsngrd');
    api = await provisionUser(account);
    await seedUploads(api, 'rsngrd');

    context = await signInContext(browser, account);
    page = await context.newPage();
    historyPage = new HistoryPage(page);
    await historyPage.useGridView();
  });

  test.afterAll(async () => {
    await context?.close();
  });

  test('reassigning a collection does not collapse the accumulated list', async () => {
    const collectionName = `Grid Reassign ${Date.now()}`;
    const collectionId = await api.content.createCollection({
      name: collectionName,
    });

    await historyPage.goto();
    await historyPage.gridCards.first().waitFor({ state: 'visible' });
    await expect(historyPage.gridCards).toHaveCount(PAGE_SIZE);

    await historyPage.loadMoreButton.click();
    await expect
      .poll(() => historyPage.gridCards.count(), { timeout: 15000 })
      .toBeGreaterThan(PAGE_SIZE);

    const countBefore = await historyPage.gridCards.count();
    const selected = (await historyPage.visibleImageIds()).slice(0, 3);

    await historyPage.selectImages(3);
    await expect(historyPage.actionBar).toBeVisible();

    const reassign = waitForReassign(page);
    await historyPage.reassignCollection(collectionName);
    const response = await reassign;
    expect(response.ok()).toBe(true);

    await expect
      .poll(() => historyPage.gridCards.count(), { timeout: 15000 })
      .toBe(countBefore);

    for (const id of selected) {
      await expect(
        historyPage.collectionBadgeIn(historyPage.cardFor(id), collectionId),
      ).toBeVisible();
    }

    const itemIds = (await api.content.getCollectionItems(collectionId)).map(
      (item) => item.itemId,
    );
    for (const id of selected) {
      expect(itemIds).toContain(id);
    }
  });
});

test('removing a shared tag preserves each image’s other assignments', async ({
  api,
  page,
  historyPage,
}) => {
  const suffix = Date.now();
  const shared = `shared${suffix}`;
  const retained = `retained${suffix}`;
  const [first, second, removed, kept, collection] = await Promise.all([
    api.content.uploadImage(),
    api.content.uploadImage(),
    api.content.createTag(shared),
    api.content.createTag(retained),
    api.content.createCollection({ name: `Unchanged ${suffix}` }),
  ]);
  await Promise.all([
    api.content.tagImage(first, removed),
    api.content.tagImage(second, removed),
    api.content.addImageToCollection(collection, second),
  ]);
  await api.content.tagImage(first, kept);

  await historyPage.useGridView();
  await historyPage.goto();
  await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
  const cards = [historyPage.cardFor(first), historyPage.cardFor(second)];
  for (const card of cards) {
    await card
      .getByRole('button', { name: 'Select image', exact: true })
      .click();
  }
  await historyPage.searchTagPicker(shared);
  const option = historyPage.tagPickerItem(shared);
  await expect(option).toHaveAttribute('aria-pressed', 'true');
  await option.click();
  await expect(option).toHaveAttribute('aria-pressed', 'false');

  const response = waitForReassign(page);
  await historyPage.applyTagPicker();
  expect((await response).ok()).toBe(true);

  for (const card of cards) {
    await expect(historyPage.tagBadgeIn(card, shared)).toBeHidden();
  }
  await expect(historyPage.tagBadgeIn(cards[0], retained)).toBeVisible();
  await expect(historyPage.tagBadgeIn(cards[1], retained)).toBeHidden();
  await expect(
    historyPage.collectionBadgeIn(cards[1], collection),
  ).toBeVisible();
  expect(await api.content.getImageTagIds(first)).toEqual([kept]);
  expect(await api.content.getImageTagIds(second)).toEqual([]);
  const items = await api.content.getCollectionItems(collection);
  expect(items.map((item) => item.itemId)).toEqual([second]);
});

test('batch tag assignment preserves a pending row tag addition', async ({
  api,
  page,
  historyPage,
}) => {
  const suffix = Date.now();
  const row = `row${suffix}`;
  const batch = `batch${suffix}`;
  const [image, first, second] = await Promise.all([
    api.content.uploadImage(),
    api.content.createTag(row),
    api.content.createTag(batch),
  ]);
  await historyPage.useTableView();
  await historyPage.goto();

  const pending = Promise.withResolvers<Route>();
  const endpoint = `**/api/images/${image}/tags/${first}`;
  await page.route(endpoint, pending.resolve, { times: 1 });
  await historyPage.searchRowTags(image, row);
  await historyPage.rowTagPickerItem(row).click();
  const route = await pending.promise;
  let response: ReturnType<typeof waitForReassign>;

  try {
    expect(route.request().method()).toBe('POST');
    await page.keyboard.press('Escape');
    await expect(historyPage.rowTagPicker).toBeHidden();
    await historyPage.selectTableRows([image]);
    await historyPage.searchTagPicker(batch);
    await historyPage.tagPickerItem(batch).click();
    response = waitForReassign(page);
    await historyPage.tagPickerApplyButton.click();
    await expect(historyPage.tagPickerApplyButton).toBeDisabled();
  } finally {
    await route.continue();
  }

  expect((await response).ok()).toBe(true);
  await expect(historyPage.actionBar).toBeHidden();
  const table = historyPage.tableRowFor(image);
  await expect(historyPage.tagBadgeIn(table, row)).toBeVisible();
  await expect(historyPage.tagBadgeIn(table, batch)).toBeVisible();
  expect((await api.content.getImageTagIds(image)).sort()).toEqual(
    [first, second].sort(),
  );
});

test.describe('History batch picker drafts', () => {
  test('switching batch pickers resets each draft and applies only the active changes', async ({
    api,
    page,
    historyPage,
  }) => {
    const name = `Switch${Date.now()}`;
    const [image, tag, collection] = await Promise.all([
      api.content.uploadImage(),
      api.content.createTag(name),
      api.content.createCollection({ name }),
    ]);

    await historyPage.useGridView();
    await historyPage.goto();
    await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
    const card = historyPage.cardFor(image);
    await card
      .getByRole('button', { name: 'Select image', exact: true })
      .click();

    const tagOption = historyPage.tagPickerItem(name);
    const collectionOption = historyPage.collectionPickerItem(name);
    const tagApply = historyPage.tagPickerApplyButton;
    const collectionApply = historyPage.collectionPickerApplyButton;

    await historyPage.searchTagPicker(name);
    await tagOption.click();
    await expect(tagOption).toHaveAttribute('aria-pressed', 'true');
    await expect(tagApply).toBeEnabled();
    await historyPage.tagPicker.getByRole('button', { name: 'Cancel' }).click();

    await historyPage.searchCollectionPicker(name);
    await expect(collectionOption).toHaveAttribute('aria-pressed', 'false');
    await expect(collectionApply).toBeDisabled();
    await collectionOption.click();
    await expect(collectionOption).toHaveAttribute('aria-pressed', 'true');
    await expect(collectionApply).toBeEnabled();
    await historyPage.collectionPicker
      .getByRole('button', { name: 'Cancel' })
      .click();

    await historyPage.searchTagPicker(name);
    await expect(tagOption).toHaveAttribute('aria-pressed', 'false');
    await expect(tagApply).toBeDisabled();
    await tagOption.click();
    await expect(tagOption).toHaveAttribute('aria-pressed', 'true');
    await historyPage.tagPicker.getByRole('button', { name: 'Cancel' }).click();

    await historyPage.searchCollectionPicker(name);
    await expect(collectionOption).toHaveAttribute('aria-pressed', 'false');
    await expect(collectionApply).toBeDisabled();
    await collectionOption.click();

    const started = Promise.withResolvers<void>();
    const release = Promise.withResolvers<void>();
    await page.route(
      '**/api/images/batch',
      async (route) => {
        started.resolve();
        await release.promise;
        await route.continue();
      },
      { times: 1 },
    );

    const response = waitForReassign(page);
    try {
      await collectionApply.click();
      await started.promise;
      await expect(collectionApply).toBeDisabled();
      await expect(collectionOption).toBeDisabled();
    } finally {
      release.resolve();
    }

    expect((await response).ok()).toBe(true);
    await expect(historyPage.actionBar).toBeHidden();
    await expect(historyPage.collectionBadgeIn(card, collection)).toBeVisible();
    const items = await api.content.getCollectionItems(collection);
    expect(items.map((item) => item.itemId)).toEqual([image]);
    expect(await api.content.getImageTagIds(image)).not.toContain(tag);
  });

  for (const kind of ['tag', 'collection'] as const) {
    test(`keeps a pending ${kind} and the selected image after cancelling Create`, async ({
      api,
      page,
      historyPage,
    }) => {
      const name = `Pending${Date.now()}`;
      const image = await api.content.uploadImage();
      const picker = {
        tag: historyPage.tagPicker,
        collection: historyPage.collectionPicker,
      }[kind];
      const title = {
        tag: 'Create Tag',
        collection: 'Create Collection',
      }[kind];
      const open = async () => {
        if (kind === 'tag') {
          await historyPage.searchTagPicker('');
        } else {
          await historyPage.openCollectionPicker();
        }
      };
      let id: string;
      if (kind === 'tag') {
        id = await api.content.createTag(name);
      } else {
        id = await api.content.createCollection({ name });
      }

      await historyPage.useGridView();
      await historyPage.goto();
      const card = historyPage.cardFor(image);
      await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
      await card
        .getByRole('button', { name: 'Select image', exact: true })
        .click();
      const selected = card.getByRole('button', { name: 'Deselect image' });
      await expect(selected).toBeVisible();
      await open();
      const option = {
        tag: historyPage.tagPickerItem(name),
        collection: historyPage.collectionPickerItem(name),
      }[kind];
      await expect(option).toHaveAttribute('aria-pressed', 'false');
      await option.click();
      await expect(option).toHaveAttribute('aria-pressed', 'true');

      await picker
        .getByRole('button', { name: new RegExp(`^${title}$`, 'i') })
        .click();
      const create = page.getByRole('dialog', { name: title });
      await expect(create).toBeVisible();
      await expect(picker).toBeHidden();
      await create.getByRole('button', { name: 'Cancel' }).click();
      await expect(create).toBeHidden();
      await expect(selected).toBeVisible();
      await open();
      await expect(option).toHaveAttribute('aria-pressed', 'true');

      const response = waitForReassign(page);
      await picker.getByRole('button', { name: 'Apply' }).click();
      expect((await response).ok()).toBe(true);
      if (kind === 'tag') {
        expect(await api.content.getImageTagIds(image)).toContain(id);
      } else {
        const items = await api.content.getCollectionItems(id);
        expect(items.map((item) => item.itemId)).toContain(image);
      }
    });
  }
});
