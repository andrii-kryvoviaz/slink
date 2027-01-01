import { type SignIn, expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import {
  FILLER_PATTERN,
  OLDER_COLLECTION,
  seedCollectionsAhead,
} from '../helpers/collections';
import { provisionUser } from '../helpers/provisioning';
import { CollectionsPage } from '../pages/CollectionsPage';
import { HistoryPage } from '../pages/HistoryPage';
import { MediaInfoPage } from '../pages/MediaInfoPage';

const TARGET_COLLECTION = 'Harbor Archive';

test.describe(
  'Single-image collection picker search',
  { tag: '@sc-1000' },
  () => {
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

    const openAssignedScene = async (signIn: SignIn, includeTarget = false) => {
      const imageId = await api.content.uploadImage();
      await api.content.addMediaToCollection(olderId, imageId);

      if (includeTarget) {
        await api.content.addMediaToCollection(targetId, imageId);
      }

      const mediaInfoPage = new MediaInfoPage(await signIn(account));
      await mediaInfoPage.goto(imageId);

      return { imageId, mediaInfoPage };
    };

    test('returns to the image picker with the new collection ready to select', async ({
      signIn,
    }) => {
      const { mediaInfoPage } = await openAssignedScene(signIn);
      await mediaInfoPage.openCollectionPicker();
      const name = `Image ${Date.now()}`;
      const id = await new CollectionsPage(mediaInfoPage.page).createIn(
        mediaInfoPage.collectionPicker,
        name,
      );
      const row = mediaInfoPage.collectionPickerItem(name);
      await expect(row).toHaveAttribute('aria-pressed', 'false');
      await row.click();
      await expect(mediaInfoPage.collectionLink(id)).toBeVisible();
      await expect(mediaInfoPage.collectionLink(olderId)).toBeVisible();
    });

    test('reconciles omitted history collection memberships after assigning', async ({
      signIn,
    }) => {
      const imageId = await api.content.uploadImage();
      await api.content.addMediaToCollection(olderId, imageId);
      const page = await signIn(account);
      const history = new HistoryPage(page);
      await history.useTableView();
      await history.goto();

      let omitted = false;
      await page.route(
        (url) => url.pathname === '/api/media',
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
      async ({ signIn }) => {
        const { imageId, mediaInfoPage } = await openAssignedScene(signIn);
        await expect(mediaInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(mediaInfoPage.collectionLinks).toHaveCount(1);

        await mediaInfoPage.openCollectionPicker();
        await expect(
          mediaInfoPage.collectionPicker
            .getByRole('button', { name: FILLER_PATTERN })
            .first(),
        ).toBeVisible();
        await expect(
          mediaInfoPage.collectionPickerItem(OLDER_COLLECTION),
        ).toHaveCount(0);
        await mediaInfoPage.searchCollections(TARGET_COLLECTION);
        const row = mediaInfoPage.collectionPickerItem(TARGET_COLLECTION);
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
        await expect(mediaInfoPage.collectionLink(targetId)).toBeVisible();
        await expect(mediaInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(mediaInfoPage.collectionLinks).toHaveCount(2);

        await mediaInfoPage.page.reload();
        await expect(mediaInfoPage.collectionLink(targetId)).toBeVisible();
        await expect(mediaInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(mediaInfoPage.collectionLinks).toHaveCount(2);
      },
    );

    test(
      'removes only the searched collection while keeping a never-fetched collection and after reload',
      { tag: '@sc-1002' },
      async ({ signIn }) => {
        const { imageId, mediaInfoPage } = await openAssignedScene(
          signIn,
          true,
        );
        await expect(mediaInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(mediaInfoPage.collectionLink(targetId)).toBeVisible();
        await expect(mediaInfoPage.collectionLinks).toHaveCount(2);

        await mediaInfoPage.openCollectionPicker();
        await expect(
          mediaInfoPage.collectionPicker
            .getByRole('button', { name: FILLER_PATTERN })
            .first(),
        ).toBeVisible();
        await expect(
          mediaInfoPage.collectionPickerItem(OLDER_COLLECTION),
        ).toHaveCount(0);
        await mediaInfoPage.searchCollections(TARGET_COLLECTION);
        const row = mediaInfoPage.collectionPickerItem(TARGET_COLLECTION);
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
        await expect(mediaInfoPage.collectionLink(targetId)).toHaveCount(0);
        await expect(mediaInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(mediaInfoPage.collectionLinks).toHaveCount(1);

        await mediaInfoPage.page.reload();
        await expect(mediaInfoPage.collectionLink(targetId)).toHaveCount(0);
        await expect(mediaInfoPage.collectionLink(olderId)).toBeVisible();
        await expect(mediaInfoPage.collectionLinks).toHaveCount(1);
      },
    );
  },
);
