import { type SignIn, expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { captureListingRequests } from '../helpers/listingRequests';
import { provisionUser } from '../helpers/provisioning';
import { live } from '../helpers/ssr';
import { HistoryPage } from '../pages/HistoryPage';

const PAGE_SIZE = 12;
const TOTAL_UPLOADS = 18;

async function seed(signIn: SignIn, label: string, count: number) {
  const account = unique(label);
  const api = await provisionUser(account);
  for (let index = 1; index <= count; index++) {
    const name = `${label}-${String(index).padStart(2, '0')}.png`;
    await api.content.uploadImage({ fileName: name });
  }
  const order = await api.content.listHistoryIds(count * 2);
  expect(order).toHaveLength(count);
  const historyPage = new HistoryPage(await signIn(account));
  return { historyPage, order };
}

test('deleting images backfills from the cursor until none are left', async ({
  signIn,
}) => {
  const { historyPage, order } = await seed(signIn, 'backfill', TOTAL_UPLOADS);
  let shown = order.slice(0, PAGE_SIZE);
  const queue = order.slice(PAGE_SIZE);
  const expectBackfill = async (deleted: string[]) => {
    shown = shown
      .filter((id) => !deleted.includes(id))
      .concat(queue.splice(0, deleted.length));
    await expect
      .poll(async () => (await historyPage.visibleImageIds()).toSorted(), {
        timeout: 15000,
      })
      .toEqual(shown.toSorted());
  };
  const deleteBatch = async () => {
    const deleted = (await historyPage.visibleImageIds()).slice(0, 3);
    await historyPage.selectImages(3);
    await historyPage.batchDelete(3);
    await expectBackfill(deleted);
  };
  const deleteSingle = async () => {
    const [deleted] = await historyPage.visibleImageIds();
    await historyPage.deleteSingle(deleted);
    await expectBackfill([deleted]);
  };

  await test.step('the first page shows the newest images', async () => {
    await historyPage.useGridView();
    await historyPage.goto();
    await expectBackfill([]);
    await expect(historyPage.loadMoreButton).toBeVisible();
  });

  await test.step('a batch delete of three brings in the next three', async () => {
    await deleteBatch();
    await expect(historyPage.gridCards).toHaveCount(PAGE_SIZE);
  });

  await test.step('a single delete brings in exactly the next one', async () => {
    await deleteSingle();
    await expect(historyPage.gridCards).toHaveCount(PAGE_SIZE);
  });

  await test.step('deleting past the remaining images only shrinks the list', async () => {
    await deleteBatch();
    await expect(historyPage.loadMoreButton).toBeHidden();
    await deleteSingle();
    await expect(historyPage.loadMoreButton).toBeHidden();
  });
});

test('deleting from the first page of two refills one image with one request', async ({
  signIn,
}) => {
  const loaded = PAGE_SIZE * 2;
  const { historyPage, order } = await seed(signIn, 'bfpages', loaded + 1);
  const { page } = historyPage;
  await historyPage.useGridView();
  await historyPage.goto();
  await live(page, historyPage.loadMoreButton);
  await expect(historyPage.gridCards).toHaveCount(PAGE_SIZE);

  await historyPage.loadMoreButton.click();
  await expect(historyPage.gridCards).toHaveCount(loaded, {
    timeout: 15000,
  });

  const reads = captureListingRequests(page, '/api/images/history');
  const [deleted] = order;
  await historyPage.deleteSingle(deleted);

  await expect(historyPage.infoLink(deleted)).toHaveCount(0);
  const expected = order.slice(1, loaded + 1);
  await expect
    .poll(async () => (await historyPage.visibleImageIds()).toSorted(), {
      timeout: 15000,
    })
    .toEqual(expected.toSorted());
  expect(reads).toHaveLength(1);
});

test('row delete keeps remaining rows and backfills the next image', async ({
  signIn,
}) => {
  const { historyPage, order } = await seed(signIn, 'bftable', TOTAL_UPLOADS);
  await historyPage.useTableView();
  await historyPage.goto();
  await historyPage.tableRows
    .locator('a[href^="/info/"]')
    .first()
    .waitFor({ state: 'visible' });

  await expect(historyPage.tableRows).toHaveCount(PAGE_SIZE);
  await expect
    .poll(async () => historyPage.visibleTableImageIds(), { timeout: 15000 })
    .toEqual(order.slice(0, PAGE_SIZE));

  const visibleBefore = await historyPage.visibleTableImageIds();

  const [deleted] = visibleBefore;
  await historyPage.deleteTableRow(deleted);

  await expect(historyPage.infoLink(deleted)).toHaveCount(0, {
    timeout: 15000,
  });
  await expect(historyPage.tableRows).toHaveCount(PAGE_SIZE, {
    timeout: 15000,
  });

  const expectedRows = visibleBefore.slice(1).concat(order[PAGE_SIZE]);
  await expect
    .poll(async () => historyPage.visibleTableImageIds(), { timeout: 15000 })
    .toEqual(expectedRows);
});
