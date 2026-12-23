import type { Download } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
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

test('a selection survives paging and batch visibility applies to all of it', async ({
  signIn,
}) => {
  const account = unique('selpage');
  const api = await provisionUser(account);
  for (let index = 1; index <= TOTAL_UPLOADS; index++) {
    const name = `selpage-${String(index).padStart(2, '0')}.png`;
    await api.content.uploadImage({ fileName: name, isPublic: false });
  }
  const page = await signIn(account);
  const historyPage = new HistoryPage(page);
  const selected = historyPage.actionBar.getByText('3 selected', {
    exact: true,
  });

  await historyPage.useTableView();
  await historyPage.goto();
  await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
  await expect(historyPage.tableRows).toHaveCount(PAGE_SIZE);
  const first = (await historyPage.visibleTableImageIds()).slice(0, 2);
  await historyPage.selectTableRows(first);

  await historyPage.goToNextTablePage();
  expect(await historyPage.tableCurrentPageNumber()).toBe(2);
  const [second] = await historyPage.visibleTableImageIds();
  await historyPage.tableRowFor(second).getByRole('checkbox').click();
  await expect(selected).toBeVisible();

  await historyPage.goToPrevTablePage();
  expect(await historyPage.tableCurrentPageNumber()).toBe(1);
  for (const id of first) {
    await expect(
      historyPage.tableRowFor(id).getByRole('checkbox'),
    ).toBeChecked();
  }
  await expect(selected).toBeVisible();

  const shown = await historyPage.visibleTableImageIds();
  const updated = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname === '/api/images/batch' &&
      response.request().method() === 'PATCH',
  );
  await historyPage.setVisibility('public');
  expect((await updated).ok()).toBe(true);

  for (const id of [...first, second]) {
    await expect
      .poll(() => api.content.getImageVisibility(id), { timeout: 15000 })
      .toBe(true);
  }
  expect(await historyPage.visibleTableImageIds()).toEqual(shown);
});
