import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { captureListingRequests } from '@e2e/helpers/listingRequests';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';
import { live } from '@e2e/helpers/ssr';
import { HistoryPage } from '@e2e/pages/HistoryPage';

const limits = { page: 12, spare: 3 } as const;

test(
  'deleting an image refills only the gap before the next full page',
  { tag: '@sc-1223' },
  async ({ browser }) => {
    const account = unique('refill');
    const api = await provisionUser(account);
    const loaded = limits.page * 2;
    const total = loaded + limits.spare;
    for (let index = 0; index < total; index++) {
      await api.content.uploadImage();
    }
    await using context = await signInContext(browser, account);
    const page = await context.newPage();
    const history = new HistoryPage(page);
    await history.useGridView();
    await history.goto();
    await live(page, history.loadMoreButton);
    await history.loadMoreButton.click();
    await expect(history.gridCards).toHaveCount(loaded);

    const requests = captureListingRequests(page, '/api/media');
    const sizes = () =>
      requests.map((url) => new URL(url).searchParams.get('limit'));
    const [deleted] = await history.visibleImageIds();
    await history.deleteSingle(deleted);
    await expect(history.infoLink(deleted)).toHaveCount(0);
    await expect.poll(sizes).toEqual(['1']);
    await expect(history.gridCards).toHaveCount(loaded);

    await history.loadMoreButton.click();
    await expect(history.gridCards).toHaveCount(total - 1);
    expect(sizes()).toEqual(['1', String(limits.page)]);
  },
);
