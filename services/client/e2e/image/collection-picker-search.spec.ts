import type { Browser, BrowserContext } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import {
  FILLER_PATTERN,
  OLDER_COLLECTION,
  seedCollectionsAhead,
} from '../helpers/collections';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { CollectionsPage } from '../pages/CollectionsPage';
import { HistoryPage } from '../pages/HistoryPage';
import { ImageInfoPage } from '../pages/ImageInfoPage';

const TARGET_COLLECTION = 'Harbor Archive';

test.describe(
  'Single-image collection picker search',
  { tag: '@sc-1000' },
  () => {
    let context: BrowserContext | undefined;
    let account: Account;
    let api: ApiClient;
    let targetId: string;
    let olderId: string;

    test.beforeAll(async () => {
      account = unique('imgcolkeep');
      api = await provisionUser(account);
      ({ targetId, olderId } = await seedCollectionsAhead(
        api,
        TARGET_COLLECTION,
      ));
    });

    const openAssignedScene = async (
      browser: Browser,
      includeTarget = false,
    ) => {
      const imageId = await api.content.uploadImage();
      await api.content.addImageToCollection(olderId, imageId);

      if (includeTarget) {
        await api.content.addImageToCollection(targetId, imageId);
      }

      context = await signInContext(browser, account);
      const imageInfoPage = new ImageInfoPage(await context.newPage());
      await imageInfoPage.goto(imageId);

      return { imageId, imageInfoPage };
    };

    test.afterEach(async () => {
      await context?.close();
      context = undefined;
    });

    test('returns to the image picker with the new collection ready to select', async ({
      browser,
    }) => {
      const { imageInfoPage } = await openAssignedScene(browser);
      await imageInfoPage.openCollectionPicker();
      const name = `Image ${Date.now()}`;
      const id = await new CollectionsPage(imageInfoPage.page).createIn(
        imageInfoPage.collectionPicker,
        name,
      );
      const row = imageInfoPage.collectionPickerItem(name);
      await expect(row).toHaveAttribute('aria-pressed', 'false');
      await row.click();
      await expect(imageInfoPage.collectionLink(id)).toBeVisible();
      await expect(imageInfoPage.collectionLink(olderId)).toBeVisible();
    });

    test('reconciles omitted history collection memberships after assigning', async ({
      browser,
    }) => {
      const imageId = await api.content.uploadImage();
      await api.content.addImageToCollection(olderId, imageId);
      context = await signInContext(browser, account);
      const page = await context.newPage();
      const history = new HistoryPage(page);
      await history.useTableView();
      await history.goto();

      let omitted = false;
      await page.route(
        (url) => url.pathname === '/api/images/history',
        async (route) => {
          const response = await route.fetch();
          const body: { data: { id: string; collections?: unknown[] }[] } =
            await response.json();
          const image = body.data.find(({ id }) => id === imageId);
          if (image) delete image.collections;
          await route.fulfill({ response, json: body });
          if (image) omitted = true;
        },
      );

      await history.pageSizeButton(12).click();
      await page
        .getByRole('option', { name: /\b24\b/ })
        .click({ timeout: 5000 });
      await expect.poll(() => omitted, { timeout: 5000 }).toBe(true);
      const row = history.tableRowFor(imageId);
      await expect(history.collectionBadgeIn(row, olderId)).toHaveCount(0);
      await history.searchRowCollections(imageId, TARGET_COLLECTION);
      const item = history.collectionPickerItem(TARGET_COLLECTION);
      await expect(item).toHaveAttribute('aria-pressed', 'false');
      await item.click();
      await expect
        .poll(async () =>
          (await api.content.getCollectionItems(targetId)).map(
            (item) => item.itemId,
          ),
        )
        .toContain(imageId);
      await expect(item).toHaveAttribute('aria-pressed', 'true');
      await page.keyboard.press('Escape');
      await expect(history.collectionPicker).toBeHidden();
      await history.searchRowCollections(imageId, TARGET_COLLECTION);
      await expect(item).toHaveAttribute('aria-pressed', 'true');
      await expect(history.collectionBadgeIn(row, olderId)).toBeVisible();
    });

    test(
      'keeps a never-fetched collection listed when adding a searched collection and after reload',
      { tag: '@sc-1002' },
      async ({ browser }) => {
        const { imageId, imageInfoPage } = await openAssignedScene(browser);
        await expect(imageInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(imageInfoPage.collectionLinks).toHaveCount(1);

        await imageInfoPage.openCollectionPicker();
        await expect(
          imageInfoPage.collectionPicker
            .getByRole('button', { name: FILLER_PATTERN })
            .first(),
        ).toBeVisible();
        await expect(
          imageInfoPage.collectionPickerItem(OLDER_COLLECTION),
        ).toHaveCount(0);
        await imageInfoPage.searchCollections(TARGET_COLLECTION);
        const row = imageInfoPage.collectionPickerItem(TARGET_COLLECTION);
        await expect(row).toHaveAttribute('aria-pressed', 'false');
        await row.click();

        await expect
          .poll(
            async () =>
              (await api.content.getCollectionItems(targetId)).map(
                (item) => item.itemId,
              ),
            { timeout: 15000 },
          )
          .toContain(imageId);
        await expect(imageInfoPage.collectionLink(targetId)).toBeVisible();
        await expect(imageInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(imageInfoPage.collectionLinks).toHaveCount(2);

        await imageInfoPage.page.reload();
        await expect(imageInfoPage.collectionLink(targetId)).toBeVisible();
        await expect(imageInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(imageInfoPage.collectionLinks).toHaveCount(2);
      },
    );

    test(
      'removes only the searched collection while keeping a never-fetched collection and after reload',
      { tag: '@sc-1002' },
      async ({ browser }) => {
        const { imageId, imageInfoPage } = await openAssignedScene(
          browser,
          true,
        );
        await expect(imageInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(imageInfoPage.collectionLink(targetId)).toBeVisible();
        await expect(imageInfoPage.collectionLinks).toHaveCount(2);

        await imageInfoPage.openCollectionPicker();
        await expect(
          imageInfoPage.collectionPicker
            .getByRole('button', { name: FILLER_PATTERN })
            .first(),
        ).toBeVisible();
        await expect(
          imageInfoPage.collectionPickerItem(OLDER_COLLECTION),
        ).toHaveCount(0);
        await imageInfoPage.searchCollections(TARGET_COLLECTION);
        const row = imageInfoPage.collectionPickerItem(TARGET_COLLECTION);
        await expect(row).toHaveAttribute('aria-pressed', 'true');
        await row.click();

        await expect
          .poll(
            async () =>
              (await api.content.getCollectionItems(targetId)).map(
                (item) => item.itemId,
              ),
            { timeout: 15000 },
          )
          .not.toContain(imageId);
        await expect(imageInfoPage.collectionLink(targetId)).toHaveCount(0);
        await expect(imageInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(imageInfoPage.collectionLinks).toHaveCount(1);

        await imageInfoPage.page.reload();
        await expect(imageInfoPage.collectionLink(targetId)).toHaveCount(0);
        await expect(imageInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(imageInfoPage.collectionLinks).toHaveCount(1);
      },
    );
  },
);
