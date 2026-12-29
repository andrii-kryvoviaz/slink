import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';
import { BookmarksPage } from '@e2e/pages/BookmarksPage';

const limits = { page: 12 } as const;
const path = '/api/bookmarks';

test(
  'bookmarks follow the next link of the last page',
  { tag: '@sc-1223' },
  async ({ browser, actor }) => {
    const owner = await actor('owner');
    const account = unique('next');
    const reader = await provisionUser(account);
    for (let index = 0; index <= limits.page; index++) {
      await reader.content.bookmarkImage(
        await owner.content.uploadImage({ isPublic: true }),
      );
    }
    await using context = await signInContext(browser, account);
    const page = await context.newPage();
    const bookmarks = new BookmarksPage(page);
    await page.route(
      (url) => url.pathname === path && url.searchParams.has('cursor'),
      async (route) => {
        const response = await route.fetch();
        const body: { meta: { next?: string; nextCursor?: string } } =
          await response.json();
        const url = new URL(route.request().url());
        body.meta.nextCursor = url.searchParams.get('cursor') ?? undefined;
        url.searchParams.set('trace', 'followed');
        body.meta.next = `${url.pathname}${url.search}`;
        await route.fulfill({ response, json: body });
      },
      { times: 1 },
    );

    await bookmarks.goto();
    await expect(bookmarks.feedItems).toHaveCount(limits.page);
    const more = page.getByRole('button', { name: 'Load More', exact: true });
    await more.click();
    await expect(bookmarks.feedItems).toHaveCount(limits.page + 1);

    const following = page.waitForRequest(
      (request) => new URL(request.url()).pathname === path,
    );
    await more.click();
    const { searchParams } = new URL((await following).url());
    expect(searchParams.get('trace')).toBe('followed');
    expect(searchParams.get('limit')).toBe(String(limits.page));
    await expect(more).toBeHidden();
  },
);
