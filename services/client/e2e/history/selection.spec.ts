import type { BrowserContext, Download, Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { HistoryPage } from '../pages/HistoryPage';

const PAGE_SIZE = 12;
const TOTAL_UPLOADS = 18;

test('batch download saves the selected images and keeps them selected', async ({
  api,
  page,
  historyPage,
}) => {
  const [first, second, other] = await Promise.all([
    api.content.uploadImage(),
    api.content.uploadImage(),
    api.content.uploadImage(),
  ]);
  const details = await Promise.all([
    api.content.getImageDetail(first),
    api.content.getImageDetail(second),
  ]);
  const filenames = details.map((detail) => detail.fileName).sort();

  await historyPage.useTableView();
  await historyPage.goto();
  await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
  await expect(historyPage.tableRowFor(other)).toBeVisible();
  await historyPage.selectTableRows([first, second]);

  const downloads: Download[] = [];
  page.on('download', (download) => downloads.push(download));
  await historyPage.actionBar
    .getByRole('button', { name: 'Download', exact: true })
    .click();

  await expect
    .poll(() =>
      downloads.map((download) => download.suggestedFilename()).sort(),
    )
    .toEqual(filenames);
  for (const download of downloads) {
    expect(await download.failure()).toBeNull();
    expect(new URL(download.url()).pathname).toBe(
      `/image/${download.suggestedFilename()}`,
    );
  }
  await expect(
    historyPage.tableRowFor(first).getByRole('checkbox'),
  ).toBeChecked();
  await expect(
    historyPage.tableRowFor(second).getByRole('checkbox'),
  ).toBeChecked();
  await expect(
    historyPage.tableRowFor(other).getByRole('checkbox'),
  ).not.toBeChecked();
});

test.describe('History table selection across pages', () => {
  test.describe.configure({ mode: 'serial' });

  let context: BrowserContext;
  let page: Page;
  let historyPage: HistoryPage;
  let api: ApiClient;

  test.beforeAll(async ({ browser }) => {
    const account = unique('selpage');
    api = await provisionUser(account);

    for (let index = 1; index <= TOTAL_UPLOADS; index++) {
      const name = `selpage-${String(index).padStart(2, '0')}.png`;
      await api.content.uploadImage({ fileName: name, isPublic: false });
    }

    context = await signInContext(browser, account);
    page = await context.newPage();
    historyPage = new HistoryPage(page);
    await historyPage.useTableView();
  });

  test.afterAll(async () => {
    await context?.close();
  });

  const selectAcrossPages = async () => {
    await historyPage.goto();
    await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
    await historyPage.tableRows
      .locator('a[href^="/info/"]')
      .first()
      .waitFor({ state: 'visible' });
    await expect(historyPage.tableRows).toHaveCount(PAGE_SIZE);

    const first = (await historyPage.visibleTableImageIds()).slice(0, 2);
    await historyPage.selectTableRows(first);

    await historyPage.goToNextTablePage();
    expect(await historyPage.tableCurrentPageNumber()).toBe(2);

    const [second] = await historyPage.visibleTableImageIds();
    await historyPage.tableRowFor(second).getByRole('checkbox').click();
    await expect(
      historyPage.actionBar.getByText('3 selected', { exact: true }),
    ).toBeVisible();

    await historyPage.goToPrevTablePage();
    expect(await historyPage.tableCurrentPageNumber()).toBe(1);

    return [...first, second];
  };

  test('selection survives paging away and back', async () => {
    const selected = await selectAcrossPages();

    for (const id of selected.slice(0, 2)) {
      await expect(
        historyPage.tableRowFor(id).getByRole('checkbox'),
      ).toBeChecked();
    }
    await expect(historyPage.actionBar).toBeVisible();
    await expect(
      historyPage.actionBar.getByText('3 selected', { exact: true }),
    ).toBeVisible();
  });

  test('batch visibility applies to rows selected on other pages', async () => {
    const selected = await selectAcrossPages();

    await historyPage.setVisibility('public');

    for (const id of selected) {
      await expect
        .poll(() => api.content.getImageVisibility(id), { timeout: 15000 })
        .toBe(true);
    }
  });
});
