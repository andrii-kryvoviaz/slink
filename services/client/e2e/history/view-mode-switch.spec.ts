import type { BrowserContext, Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { captureListingRequests, refresh } from '../helpers/listingRequests';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { beforeMount, inert, live, render } from '../helpers/ssr';
import { HistoryPage } from '../pages/HistoryPage';

const limits = { page: 12, pages: 2 } as const;
const uploads = limits.page * limits.pages + 1;

const seedUploads = async (api: ApiClient, prefix: string) => {
  for (let index = 1; index <= uploads; index++) {
    const name = `${prefix}-${String(index).padStart(2, '0')}.png`;
    await api.content.uploadImage({ fileName: name });
  }
};

test.describe('History view mode pagination', () => {
  test.describe.configure({ mode: 'serial' });

  let context: BrowserContext;
  let page: Page;
  let historyPage: HistoryPage;
  let api: ApiClient;

  test.beforeAll(async ({ browser }) => {
    const account = unique('vmsw');
    api = await provisionUser(account);
    await seedUploads(api, 'vmsw');

    context = await signInContext(browser, account);
    page = await context.newPage();
    historyPage = new HistoryPage(page);
  });

  test.afterAll(async () => {
    await context?.close();
  });

  test('grid accumulated -> table resets to page 1', async () => {
    await historyPage.useGridView();
    await beforeMount(page, '/history', async () => {
      await inert(page, historyPage.loadMoreButton);
      await expect(historyPage.loadMoreButton).toHaveCSS('opacity', '1');
    });
    await live(page, historyPage.loadMoreButton);

    await historyPage.gridCards.first().waitFor({ state: 'visible' });
    await expect(historyPage.gridCards).toHaveCount(limits.page);

    const first = await historyPage.visibleImageIds();
    await historyPage.loadMoreButton.click();
    await expect
      .poll(() => historyPage.gridCards.count(), { timeout: 15000 })
      .toBeGreaterThan(limits.page);

    const later = (await historyPage.visibleImageIds()).find(
      (id) => !first.includes(id),
    );
    if (!later) throw new Error('Missing second page');
    const card = historyPage.cardFor(later);
    await card.hover();
    await card.getByRole('button', { name: 'Select image' }).click();
    await expect(historyPage.deleteButton).toBeVisible();
    await historyPage.switchViewMode('Table');

    await expect(
      historyPage.tableRows.filter({ has: page.locator('a[href^="/info/"]') }),
    ).toHaveCount(limits.page);
    await expect(historyPage.currentTablePageButton).toHaveAttribute(
      'aria-label',
      'Current page 1',
    );
    expect(await historyPage.visibleTableImageIds()).not.toContain(later);
    await expect(historyPage.actionBar).toBeVisible();
    await expect(
      historyPage.actionBar.getByText('1 selected', { exact: true }),
    ).toBeVisible();
  });

  test('table page 2 -> grid resets to page 1', async () => {
    await historyPage.useTableView();
    await historyPage.goto();

    await historyPage.tableRows
      .locator('a[href^="/info/"]')
      .first()
      .waitFor({ state: 'visible' });
    await expect(historyPage.tableRows).toHaveCount(limits.page);

    const [firstPageFirstId] = await historyPage.visibleTableImageIds();

    await historyPage.goToNextTablePage();
    expect(await historyPage.tableCurrentPageNumber()).toBe(2);

    await historyPage.switchViewMode('Grid');

    await historyPage.gridCards.first().waitFor({ state: 'visible' });
    await expect
      .poll(async () => (await historyPage.visibleImageIds())[0], {
        timeout: 15000,
      })
      .toBe(firstPageFirstId);
  });

  test('an auth refresh keeps the current History table page', async () => {
    await historyPage.useTableView();
    await historyPage.goto();
    const release = await refresh(page, '/api/images/history');
    await historyPage.goToNextTablePage();
    expect(await historyPage.tableCurrentPageNumber()).toBe(limits.pages);
    const ids = await historyPage.visibleTableImageIds();

    await release();
    await page.evaluate(() => new Promise<number>(requestAnimationFrame));
    expect(await historyPage.tableCurrentPageNumber()).toBe(limits.pages);
    expect(await historyPage.visibleTableImageIds()).toEqual(ids);
    await historyPage.goToNextTablePage();
    expect(await historyPage.tableCurrentPageNumber()).toBe(limits.pages + 1);
    await expect(historyPage.tableRows).toHaveCount(1);
    expect(ids).not.toContain((await historyPage.visibleTableImageIds())[0]);
  });

  test('grid and list keep the loaded rows and cursor without reloading', async () => {
    await historyPage.useGridView();
    await historyPage.goto();
    const requests = captureListingRequests(page, '/api/images/history');
    await historyPage.loadMoreButton.click();
    await expect(historyPage.gridCards).toHaveCount(uploads - 1);
    const ids = (await historyPage.visibleImageIds()).sort();
    const loaded = [...requests];

    await historyPage.switchViewMode('List');
    const rows = page.locator('main ul[role="list"] > li');
    await expect(rows).toHaveCount(ids.length);
    expect((await historyPage.visibleImageIds()).sort()).toEqual(ids);
    await historyPage.switchViewMode('Grid');
    await expect(rows).toHaveCount(0);
    await expect(historyPage.gridCards).toHaveCount(ids.length);
    expect((await historyPage.visibleImageIds()).sort()).toEqual(ids);
    expect(requests).toEqual(loaded);

    await historyPage.loadMoreButton.click();
    await expect(historyPage.gridCards).toHaveCount(uploads);
    await expect(historyPage.loadMoreButton).toBeHidden();
  });
});

test.describe('History list rows before hydration', () => {
  test.use({
    javaScriptEnabled: false,
    viewport: { width: 480, height: 900 },
  });

  test('keeps the hidden row pickers out of sight', async ({
    api,
    page,
    historyPage,
  }) => {
    const id = await api.content.uploadImage();
    await historyPage.useListView();
    await render(page, HistoryPage.URL);
    const row = page.locator('main ul[role="list"] > li').filter({
      has: page.locator(`a[href="/info/${id}"]`),
    });
    await expect(row).toBeVisible();
    await expect(
      row.getByRole('button', { name: /^(Collections|Tags)$/ }),
    ).toHaveCount(0);
  });
});
