import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { BookmarksPage } from '@e2e/pages/BookmarksPage';

const limits = { page: 12 } as const;

test('a bookmark with a broken image reports an error instead of a missing image', async ({
  signIn,
  actor,
}) => {
  const owner = await actor('owner');
  const account = unique('broken');
  const reader = await provisionUser(account);
  const broken = await owner.content.uploadImage({ isPublic: true });
  await reader.content.bookmarkMedia(broken);
  for (let index = 0; index < limits.page; index++) {
    await reader.content.bookmarkMedia(
      await owner.content.uploadImage({ isPublic: true }),
    );
  }

  const page = await signIn(account);
  const bookmarks = new BookmarksPage(page);
  await page.route(
    (url) =>
      url.pathname === '/api/bookmarks' && url.searchParams.has('cursor'),
    async (route) => {
      const response = await route.fetch();
      const body: { data: { resource: { owner?: unknown } }[] } =
        await response.json();
      delete body.data[0].resource.owner;
      await route.fulfill({ response, json: body });
    },
    { times: 1 },
  );

  await bookmarks.goto();
  await expect(bookmarks.feedItems).toHaveCount(limits.page);
  await page.getByRole('button', { name: 'Load More', exact: true }).click();

  await expect(page.getByRole('alert')).toHaveText('Could not load items');
  await expect(bookmarks.unavailableItem()).toHaveCount(0);

  await page.getByRole('button', { name: 'Retry', exact: true }).click();
  await expect(bookmarks.cardFor(broken)).toBeVisible();
});
