import type { Browser, BrowserContext, Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { fillerTagName, seedTags } from '../helpers/tags';
import { HistoryPage } from '../pages/HistoryPage';
import { ImageInfoPage } from '../pages/ImageInfoPage';

const TARGET_TAG = 'tv';
const FEW_FILLERS = 3;
const PAST_FIRST_PAGE_FILLERS = 55;

const REMOVABLE_TAG = 'a00';

type Catalogue = {
  account: Account;
  api: ApiClient;
  targetTagId: string;
};

type Scene = Catalogue & {
  page: Page;
  imageId: string;
};

const seedCatalogue = async (fillerCount: number): Promise<Catalogue> => {
  const account = unique('imgtagsrch');
  const api = await provisionUser(account);
  const targetTagId = await seedTags(api, fillerCount, TARGET_TAG);

  return { account, api, targetTagId };
};

test.describe('Single-image tag picker search', { tag: '@sc-998' }, () => {
  let context: BrowserContext | undefined;
  let fewTags: Catalogue;
  let manyTags: Catalogue;
  let removableTagId: string;

  test.beforeAll(async () => {
    fewTags = await seedCatalogue(FEW_FILLERS);
    manyTags = await seedCatalogue(PAST_FIRST_PAGE_FILLERS);
    removableTagId = await manyTags.api.content.createTag(REMOVABLE_TAG);
  });

  const openScene = async (
    browser: Browser,
    catalogue: Catalogue,
  ): Promise<Scene> => {
    const imageId = await catalogue.api.content.uploadImage();

    context = await signInContext(browser, catalogue.account);
    const page = await context.newPage();

    return { ...catalogue, page, imageId };
  };

  test.afterEach(async () => {
    await context?.close();
    context = undefined;
  });

  test('finds and assigns a tag that sorts after the first fifty tags on the info page', async ({
    browser,
  }) => {
    const { api, page, imageId, targetTagId } = await openScene(
      browser,
      manyTags,
    );
    const imageInfoPage = new ImageInfoPage(page);
    await imageInfoPage.goto(imageId);

    await imageInfoPage.searchTags(TARGET_TAG);

    const row = imageInfoPage.tagPickerItem(TARGET_TAG);
    await expect(row).toBeVisible();
    await expect(row).toHaveAttribute('aria-pressed', 'false');
    await expect(
      imageInfoPage.tagPicker.getByText('No matches found'),
    ).toHaveCount(0);

    await row.click();

    await expect
      .poll(() => api.content.getImageTagIds(imageId), { timeout: 15000 })
      .toContain(targetTagId);
  });

  test('shows the search input on the info page when the user has only a few tags', async ({
    browser,
  }) => {
    const { page, imageId } = await openScene(browser, fewTags);
    const imageInfoPage = new ImageInfoPage(page);
    await imageInfoPage.goto(imageId);

    await imageInfoPage.openTagPicker();

    await expect(imageInfoPage.tagPickerItem(TARGET_TAG)).toBeVisible();
    await expect(imageInfoPage.tagSearchInput).toBeVisible();
  });

  test('accepts a second tag selection while the first assignment is pending', async ({
    browser,
  }) => {
    const { api, page, imageId, targetTagId } = await openScene(
      browser,
      fewTags,
    );
    const imageInfoPage = new ImageInfoPage(page);
    const started = Promise.withResolvers<void>();
    const release = Promise.withResolvers<void>();
    await page.route(
      `**/api/images/${imageId}/tags/${targetTagId}`,
      async (route) => {
        if (route.request().method() !== 'POST') return route.fallback();
        started.resolve();
        await release.promise;
        await route.continue();
      },
    );

    await imageInfoPage.goto(imageId);
    await imageInfoPage.openTagPicker();
    try {
      await imageInfoPage.tagPickerItem(TARGET_TAG).click();
      await started.promise;
      await imageInfoPage.tagPickerItem(fillerTagName(1)).click();
      release.resolve();
      await expect
        .poll(() => api.content.getImageTagIds(imageId))
        .toHaveLength(2);
    } finally {
      release.resolve();
    }
  });

  test('sends a queued second tag selection after leaving the image page', async ({
    browser,
  }) => {
    const { api, page, imageId, targetTagId } = await openScene(
      browser,
      fewTags,
    );
    const imageInfoPage = new ImageInfoPage(page);
    const started = Promise.withResolvers<void>();
    const release = Promise.withResolvers<void>();
    await page.route(
      `**/api/images/${imageId}/tags/${targetTagId}`,
      async (route) => {
        if (route.request().method() !== 'POST') return route.fallback();
        started.resolve();
        await release.promise;
        await route.continue();
      },
    );

    await imageInfoPage.goto(imageId);
    const origin = await page.evaluate(() => performance.timeOrigin);
    await imageInfoPage.openTagPicker();
    try {
      await imageInfoPage.tagPickerItem(TARGET_TAG).click();
      await started.promise;
      await imageInfoPage.tagPickerItem(fillerTagName(1)).click();
      await page.keyboard.press('Escape');
      await page.getByRole('link', { name: 'History', exact: true }).click();
      await expect(page).toHaveURL(/\/history$/);
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
      release.resolve();
      await expect
        .poll(() => api.content.getImageTagIds(imageId), { timeout: 15000 })
        .toHaveLength(2);
    } finally {
      release.resolve();
    }
  });

  test('lists a searched tag in the history row after assigning it from the row menu', async ({
    browser,
  }) => {
    const { page, imageId } = await openScene(browser, manyTags);
    const historyPage = new HistoryPage(page);
    await historyPage.useTableView();
    await historyPage.goto();

    await historyPage.searchRowTags(imageId, TARGET_TAG);

    const row = historyPage.rowTagPickerItem(TARGET_TAG);
    await expect(row).toBeVisible();
    await expect(row).toHaveAttribute('aria-pressed', 'false');

    await row.click();

    await expect(
      historyPage.tableRowTagLink(imageId, TARGET_TAG),
    ).toBeVisible();
  });

  test.describe(
    'Tag lists retain tags outside the picker catalog',
    { tag: '@sc-1003' },
    () => {
      test('keeps a never-fetched tag in the history row after adding a default-list tag', async ({
        browser,
      }) => {
        const { api, page, imageId, targetTagId } = await openScene(
          browser,
          manyTags,
        );
        await api.content.tagImage(imageId, targetTagId);
        const historyPage = new HistoryPage(page);
        await historyPage.useTableView();
        await historyPage.goto();
        await expect(
          historyPage.tableRowTagLink(imageId, TARGET_TAG),
        ).toBeVisible();

        await historyPage.searchRowTags(imageId, 'a01');
        await historyPage.rowTagPickerItem('a01').click();

        await expect
          .poll(() => api.content.getImageTagIds(imageId), { timeout: 15000 })
          .toHaveLength(2);
        await expect(historyPage.tableRowTagLink(imageId, 'a01')).toBeVisible();
        await expect(
          historyPage.tableRowTagLink(imageId, TARGET_TAG),
        ).toBeVisible();
      });

      test('keeps a never-fetched tag on the info page after adding a default-list tag and reloading', async ({
        browser,
      }) => {
        const { api, page, imageId, targetTagId } = await openScene(
          browser,
          manyTags,
        );
        await api.content.tagImage(imageId, targetTagId);
        const imageInfoPage = new ImageInfoPage(page);
        await imageInfoPage.goto(imageId);
        await expect(imageInfoPage.tagLink(TARGET_TAG)).toBeVisible();

        await imageInfoPage.searchTags('a01');
        await imageInfoPage.tagPickerItem('a01').click();

        await expect
          .poll(() => api.content.getImageTagIds(imageId), { timeout: 15000 })
          .toHaveLength(2);
        await expect(imageInfoPage.tagLink('a01')).toBeVisible();
        await expect(imageInfoPage.tagLink(TARGET_TAG)).toBeVisible();

        await page.reload();
        await expect(imageInfoPage.tagLink('a01')).toBeVisible();
        await expect(imageInfoPage.tagLink(TARGET_TAG)).toBeVisible();
      });

      test('keeps a never-fetched tag in the history row after removing a default-list tag', async ({
        browser,
      }) => {
        const { api, page, imageId, targetTagId } = await openScene(
          browser,
          manyTags,
        );
        await api.content.tagImage(imageId, removableTagId);
        await api.content.tagImage(imageId, targetTagId);
        const historyPage = new HistoryPage(page);
        await historyPage.useTableView();
        await historyPage.goto();
        await expect(
          historyPage.tableRowTagLink(imageId, REMOVABLE_TAG),
        ).toBeVisible();
        await expect(
          historyPage.tableRowTagLink(imageId, TARGET_TAG),
        ).toBeVisible();

        await historyPage.searchRowTags(imageId, REMOVABLE_TAG);
        await historyPage.rowTagPickerItem(REMOVABLE_TAG).click();

        await expect
          .poll(() => api.content.getImageTagIds(imageId), { timeout: 15000 })
          .toEqual([targetTagId]);
        await expect(
          historyPage.tableRowTagLink(imageId, TARGET_TAG),
        ).toBeVisible();
        await expect(
          historyPage.tableRowTagLink(imageId, REMOVABLE_TAG),
        ).toHaveCount(0);
      });
    },
  );
});
