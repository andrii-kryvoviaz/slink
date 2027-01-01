import type { Page } from '@playwright/test';

import { type SignIn, expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { provisionUser } from '../helpers/provisioning';
import { fillerTagName, seedTags } from '../helpers/tags';
import { HistoryPage } from '../pages/HistoryPage';
import { MediaInfoPage } from '../pages/MediaInfoPage';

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
  let fewTags: Catalogue;
  let manyTags: Catalogue;
  let removableTagId: string;

  test.beforeAll(async () => {
    fewTags = await seedCatalogue(FEW_FILLERS);
    manyTags = await seedCatalogue(PAST_FIRST_PAGE_FILLERS);
    removableTagId = await manyTags.api.content.createTag(REMOVABLE_TAG);
  });

  const openScene = async (
    signIn: SignIn,
    catalogue: Catalogue,
  ): Promise<Scene> => {
    const imageId = await catalogue.api.content.uploadImage();

    const page = await signIn(catalogue.account);

    return { ...catalogue, page, imageId };
  };

  test('finds and assigns a tag that sorts after the first fifty tags on the info page', async ({
    signIn,
  }) => {
    const { api, page, imageId, targetTagId } = await openScene(
      signIn,
      manyTags,
    );
    const mediaInfoPage = new MediaInfoPage(page);
    await mediaInfoPage.goto(imageId);

    await mediaInfoPage.searchTags(TARGET_TAG);

    const row = mediaInfoPage.tagPickerItem(TARGET_TAG);
    await expect(row).toBeVisible();
    await expect(row).toHaveAttribute('aria-pressed', 'false');
    await expect(
      mediaInfoPage.tagPicker.getByText('No matches found'),
    ).toHaveCount(0);

    await row.click();

    await expect
      .poll(() => api.content.getMediaTagIds(imageId), { timeout: 15000 })
      .toContain(targetTagId);
  });

  test('shows the search input on the info page when the user has only a few tags', async ({
    signIn,
  }) => {
    const { page, imageId } = await openScene(signIn, fewTags);
    const mediaInfoPage = new MediaInfoPage(page);
    await mediaInfoPage.goto(imageId);

    await mediaInfoPage.openTagPicker();

    await expect(mediaInfoPage.tagPickerItem(TARGET_TAG)).toBeVisible();
    await expect(mediaInfoPage.tagSearchInput).toBeVisible();
  });

  test('accepts a second tag selection while the first assignment is pending', async ({
    hold,
    signIn,
  }) => {
    const { api, page, imageId, targetTagId } = await openScene(
      signIn,
      fewTags,
    );
    const mediaInfoPage = new MediaInfoPage(page);
    const assignment = await hold(
      `**/api/media/${imageId}/tags/${targetTagId}`,
      'POST',
      { page },
    );

    await mediaInfoPage.goto(imageId);
    await mediaInfoPage.openTagPicker();
    await mediaInfoPage.tagPickerItem(TARGET_TAG).click();
    await assignment.started;
    await mediaInfoPage.tagPickerItem(fillerTagName(1)).click();
    assignment.release();
    await expect
      .poll(() => api.content.getMediaTagIds(imageId))
      .toHaveLength(2);
  });

  test('sends a queued second tag selection after leaving the image page', async ({
    hold,
    signIn,
  }) => {
    const { api, page, imageId, targetTagId } = await openScene(
      signIn,
      fewTags,
    );
    const mediaInfoPage = new MediaInfoPage(page);
    const assignment = await hold(
      `**/api/media/${imageId}/tags/${targetTagId}`,
      'POST',
      { page },
    );

    await mediaInfoPage.goto(imageId);
    const origin = await page.evaluate(() => performance.timeOrigin);
    await mediaInfoPage.openTagPicker();
    await mediaInfoPage.tagPickerItem(TARGET_TAG).click();
    await assignment.started;
    await mediaInfoPage.tagPickerItem(fillerTagName(1)).click();
    await page.keyboard.press('Escape');
    await page.getByRole('link', { name: 'History', exact: true }).click();
    await expect(page).toHaveURL(/\/history$/);
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
    assignment.release();
    await expect
      .poll(() => api.content.getMediaTagIds(imageId), { timeout: 15000 })
      .toHaveLength(2);
  });

  test('lists a searched tag in the history row after assigning it from the row menu', async ({
    signIn,
  }) => {
    const { page, imageId } = await openScene(signIn, manyTags);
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
        signIn,
      }) => {
        const { api, page, imageId, targetTagId } = await openScene(
          signIn,
          manyTags,
        );
        await api.content.tagMedia(imageId, targetTagId);
        const historyPage = new HistoryPage(page);
        await historyPage.useTableView();
        await historyPage.goto();
        await expect(
          historyPage.tableRowTagLink(imageId, TARGET_TAG),
        ).toBeVisible();

        await historyPage.searchRowTags(imageId, 'a01');
        await historyPage.rowTagPickerItem('a01').click();

        await expect
          .poll(() => api.content.getMediaTagIds(imageId), { timeout: 15000 })
          .toHaveLength(2);
        await expect(historyPage.tableRowTagLink(imageId, 'a01')).toBeVisible();
        await expect(
          historyPage.tableRowTagLink(imageId, TARGET_TAG),
        ).toBeVisible();
      });

      test('keeps a never-fetched tag on the info page after adding a default-list tag and reloading', async ({
        signIn,
      }) => {
        const { api, page, imageId, targetTagId } = await openScene(
          signIn,
          manyTags,
        );
        await api.content.tagMedia(imageId, targetTagId);
        const mediaInfoPage = new MediaInfoPage(page);
        await mediaInfoPage.goto(imageId);
        await expect(mediaInfoPage.tagLink(TARGET_TAG)).toBeVisible();

        await mediaInfoPage.searchTags('a01');
        await mediaInfoPage.tagPickerItem('a01').click();

        await expect
          .poll(() => api.content.getMediaTagIds(imageId), { timeout: 15000 })
          .toHaveLength(2);
        await expect(mediaInfoPage.tagLink('a01')).toBeVisible();
        await expect(mediaInfoPage.tagLink(TARGET_TAG)).toBeVisible();

        await page.reload();
        await expect(mediaInfoPage.tagLink('a01')).toBeVisible();
        await expect(mediaInfoPage.tagLink(TARGET_TAG)).toBeVisible();
      });

      test('keeps a never-fetched tag in the history row after removing a default-list tag', async ({
        signIn,
      }) => {
        const { api, page, imageId, targetTagId } = await openScene(
          signIn,
          manyTags,
        );
        await api.content.tagMedia(imageId, removableTagId);
        await api.content.tagMedia(imageId, targetTagId);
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
          .poll(() => api.content.getMediaTagIds(imageId), { timeout: 15000 })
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
