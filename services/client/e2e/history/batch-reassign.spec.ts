import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { answer, capture, endpoint } from '../helpers/batch';
import { provisionUser } from '../helpers/provisioning';
import { HistoryPage } from '../pages/HistoryPage';

const PAGE_SIZE = 12;
const TOTAL_UPLOADS = 18;

const seedUploads = async (api: ApiClient, prefix: string) => {
  for (let index = 1; index <= TOTAL_UPLOADS; index++) {
    const name = `${prefix}-${String(index).padStart(2, '0')}.png`;
    await api.content.uploadImage({ fileName: name });
  }
};

test.describe('History batch reassign on a table page', () => {
  test.describe.configure({ mode: 'serial' });

  let account: Account;
  let page: Page;
  let historyPage: HistoryPage;
  let api: ApiClient;

  test.beforeAll(async () => {
    account = unique('rsntbl');
    api = await provisionUser(account);
    await seedUploads(api, 'rsntbl');
  });

  test.beforeEach(async ({ signIn }) => {
    page = await signIn(account);
    historyPage = new HistoryPage(page);
    await historyPage.useTableView();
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

    const reassign = answer(page, 'collections');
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

    const reassign = answer(page, 'tags');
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

test('re-applying a tag to a partially tagged selection keeps a single badge and a live UI', async ({
  signIn,
}) => {
  const account = unique('rdup');
  const api = await provisionUser(account);
  const [preTaggedId] = await Promise.all([
    api.content.uploadImage(),
    api.content.uploadImage(),
    api.content.uploadImage(),
  ]);
  const tagName = `rduptag${Date.now()}`;
  const tagId = await api.content.createTag(tagName);
  await api.content.tagImage(preTaggedId, tagId);

  const page = await signIn(account);
  const pageErrors: Error[] = [];
  page.on('pageerror', (error) => pageErrors.push(error));
  const historyPage = new HistoryPage(page);
  await historyPage.useGridView();
  await historyPage.goto();
  await expect(historyPage.gridCards).toHaveCount(3);

  await historyPage.selectImages(3);
  await expect(historyPage.actionBar).toBeVisible();

  const reassign = answer(page, 'tags');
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

test('reassigning a collection does not collapse the accumulated list', async ({
  signIn,
}) => {
  const account = unique('rsngrd');
  const api = await provisionUser(account);
  await seedUploads(api, 'rsngrd');

  const page = await signIn(account);
  const historyPage = new HistoryPage(page);
  await historyPage.useGridView();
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

  const reassign = answer(page, 'collections');
  await historyPage.reassignCollection(collectionName);
  const response = await reassign;
  expect(response.ok()).toBe(true);

  for (const id of selected) {
    await expect(
      historyPage.collectionBadgeIn(historyPage.cardFor(id), collectionId),
    ).toBeVisible();
  }
  await expect(historyPage.gridCards).toHaveCount(countBefore);

  const itemIds = (await api.content.getCollectionItems(collectionId)).map(
    (item) => item.itemId,
  );
  for (const id of selected) {
    expect(itemIds).toContain(id);
  }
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
      .getByRole('button', { name: 'Select media', exact: true })
      .click();
  }
  await historyPage.searchTagPicker(shared);
  const option = historyPage.tagPickerItem(shared);
  await expect(option).toHaveAttribute('aria-pressed', 'true');
  await option.click();
  await expect(option).toHaveAttribute('aria-pressed', 'false');

  const response = answer(page, 'tags');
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

for (const kind of ['tag', 'collection'] as const) {
  test(`changing another ${kind} leaves a ${kind} that only some images have as it is`, async ({
    api,
    page,
    historyPage,
  }) => {
    const suffix = Date.now();
    const names = {
      partial: `partial${suffix}`,
      shared: `shared${suffix}`,
      added: `added${suffix}`,
    };
    const create = {
      tag: (name: string) => api.content.createTag(name),
      collection: (name: string) => api.content.createCollection({ name }),
    }[kind];
    const attach = {
      tag: (image: string, id: string) => api.content.tagImage(image, id),
      collection: (image: string, id: string) =>
        api.content.addImageToCollection(id, image),
    }[kind];
    const [first, second] = [
      await api.content.uploadImage(),
      await api.content.uploadImage(),
    ];
    const [partial, shared, added] = [
      await create(names.partial),
      await create(names.shared),
      await create(names.added),
    ];
    await attach(first, partial);
    await attach(first, shared);
    await attach(second, shared);

    await historyPage.useGridView();
    await historyPage.goto();
    await historyPage.selectCards(first, second);
    const search = (name: string) => {
      if (kind === 'tag') return historyPage.searchTagPicker(name);
      return historyPage.searchCollectionPicker(name);
    };
    const option = (name: string) => {
      if (kind === 'tag') return historyPage.tagPickerItem(name);
      return historyPage.collectionPickerItem(name);
    };

    await search(names.partial);
    await expect(option(names.partial)).toHaveAttribute(
      'aria-pressed',
      'mixed',
    );
    await search(names.shared);
    await option(names.shared).click();
    await expect(option(names.shared)).toHaveAttribute('aria-pressed', 'false');
    await search(names.added);
    await option(names.added).click();
    await expect(option(names.added)).toHaveAttribute('aria-pressed', 'true');

    const sent = capture(page, `${kind}s`);
    const response = answer(page, `${kind}s`);
    if (kind === 'tag') await historyPage.applyTagPicker();
    else await historyPage.applyCollectionPicker();
    expect((await response).ok()).toBe(true);
    expect(sent).toEqual([
      {
        ids: [first, second],
        add: [added],
        remove: [shared],
      },
    ]);

    const badge = (image: string, name: string, id: string) => {
      const card = historyPage.cardFor(image);
      if (kind === 'tag') return historyPage.tagBadgeIn(card, name);
      return historyPage.collectionBadgeIn(card, id);
    };
    await expect(badge(first, names.partial, partial)).toBeVisible();
    await expect(badge(second, names.partial, partial)).toHaveCount(0);
    for (const image of [first, second]) {
      await expect(badge(image, names.added, added)).toBeVisible();
      await expect(badge(image, names.shared, shared)).toHaveCount(0);
    }

    if (kind === 'tag') {
      expect((await api.content.getImageTagIds(first)).sort()).toEqual(
        [partial, added].sort(),
      );
      expect(await api.content.getImageTagIds(second)).toEqual([added]);
      return;
    }
    const members = async (id: string) =>
      (await api.content.getCollectionItems(id))
        .map((item) => item.itemId)
        .sort();
    expect(await members(partial)).toEqual([first]);
    expect(await members(shared)).toEqual([]);
    expect(await members(added)).toEqual([first, second].sort());
  });
}

test('a batch tag assignment waits for pending row writes and keeps the saved row tag', async ({
  hold,
  api,
  page,
  historyPage,
}) => {
  const suffix = Date.now();
  const row = `row${suffix}`;
  const batch = `batch${suffix}`;
  const [saved, failed, first, second] = await Promise.all([
    api.content.uploadImage(),
    api.content.uploadImage(),
    api.content.createTag(row),
    api.content.createTag(batch),
  ]);
  await historyPage.useTableView();
  await historyPage.goto();

  const tagRow = async (image: string) => {
    const write = await hold(`**/api/media/${image}/tags/${first}`, 'POST');
    await historyPage.searchRowTags(image, row);
    await historyPage.rowTagPickerItem(row).click();
    await write.started;
    await page.keyboard.press('Escape');
    await expect(historyPage.rowTagPicker).toBeHidden();
    return write;
  };
  const success = await tagRow(saved);
  const failure = await tagRow(failed);

  const sent = capture(page, 'tags');
  const settled = () =>
    page.evaluate(() => new Promise<number>(requestAnimationFrame));

  await historyPage.selectTableRows([saved, failed]);
  await historyPage.searchTagPicker(batch);
  await historyPage.tagPickerItem(batch).click();
  const response = answer(page, 'tags');
  await historyPage.tagPickerApplyButton.click();
  await expect(historyPage.tagPickerApplyButton).toBeDisabled();
  await settled();
  expect(sent).toHaveLength(0);

  const rejected = page.waitForResponse(
    (result) => result.url().includes(failed) && result.status() === 503,
  );
  failure.release((route) =>
    route.fulfill({ status: 503, json: { message: 'Temporary tag failure' } }),
  );
  await (await rejected).finished();
  await settled();
  expect(sent).toHaveLength(0);
  success.release();

  expect((await response).ok()).toBe(true);
  expect(sent).toHaveLength(1);
  await expect(historyPage.actionBar).toBeHidden();
  const kept = historyPage.tableRowFor(saved);
  const other = historyPage.tableRowFor(failed);
  await expect(historyPage.tagBadgeIn(kept, row)).toBeVisible();
  await expect(historyPage.tagBadgeIn(kept, batch)).toBeVisible();
  await expect(historyPage.tagBadgeIn(other, batch)).toBeVisible();
  await expect(historyPage.tagBadgeIn(other, row)).toBeHidden();
  expect((await api.content.getImageTagIds(saved)).sort()).toEqual(
    [first, second].sort(),
  );
  expect(await api.content.getImageTagIds(failed)).toEqual([second]);
});

test.describe('History batch picker drafts', () => {
  test('switching batch pickers resets each draft and applies only the active changes', async ({
    hold,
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
      .getByRole('button', { name: 'Select media', exact: true })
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

    const update = await hold(`**${endpoint('collections')}`, 'POST');

    const response = answer(page, 'collections');
    await collectionApply.click();
    await update.started;
    await expect(collectionApply).toBeDisabled();
    await expect(collectionOption).toBeDisabled();
    update.release();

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
        .getByRole('button', { name: 'Select media', exact: true })
        .click();
      const selected = card.getByRole('button', { name: 'Deselect media' });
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

      const response = answer(page, `${kind}s`);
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
