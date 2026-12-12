import type { Browser, BrowserContext, Page, Route } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { type Account, unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { initial } from '../helpers/ssr';
import { tick } from '../helpers/time';
import { NotificationsPage } from '../pages/NotificationsPage';

const CHIPS = ['All', 'Unread', 'Comments', 'Replies', 'Bookmarks'] as const;

const UNHANDLED_ERROR = /uncaught|unhandled/i;

async function seedMixed(): Promise<Account> {
  const owner = unique('filter-owner');
  const ownerApi = await provisionUser(owner);
  const firstReaderApi = await provisionUser(unique('filter-first'));
  const secondReaderApi = await provisionUser(unique('filter-second'));
  const thirdReaderApi = await provisionUser(unique('filter-third'));

  const commentedImage = await ownerApi.content.uploadImage({ isPublic: true });
  const bookmarkedImage = await ownerApi.content.uploadImage({
    isPublic: true,
  });
  const repliedImage = await ownerApi.content.uploadImage({ isPublic: true });

  await firstReaderApi.content.bookmarkImage(bookmarkedImage);
  await secondReaderApi.content.createComment(
    commentedImage,
    'a plain comment',
  );
  const ownerNoteId = await ownerApi.content.createComment(
    repliedImage,
    'owner note',
  );
  await thirdReaderApi.content.createReply(
    repliedImage,
    ownerNoteId,
    'a reply to owner',
  );

  return owner;
}

async function withFiltersPage(
  browser: Browser,
  owner: Account,
  run: (
    notificationsPage: NotificationsPage,
    page: Page,
    main: string,
  ) => Promise<void>,
  setup?: (page: Page) => Promise<void>,
) {
  let context: BrowserContext | undefined;

  try {
    context = await signInContext(browser, owner);
    const page = await context.newPage();
    await setup?.(page);
    const notificationsPage = new NotificationsPage(page);
    const main = await initial(page, '/notifications', '/api/notifications');
    await expect(notificationsPage.filterGroup).toBeVisible();
    await run(notificationsPage, page, main);
  } finally {
    await context?.close();
  }
}

function collectPageErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  page.on('console', (message) => {
    if (message.type() === 'error' && UNHANDLED_ERROR.test(message.text())) {
      errors.push(message.text());
    }
  });

  return errors;
}

async function expectOnlySelected(
  notificationsPage: NotificationsPage,
  selected: (typeof CHIPS)[number],
) {
  for (const label of CHIPS) {
    await expect(notificationsPage.filterChip(label)).toHaveAttribute(
      'aria-checked',
      String(label === selected),
    );
  }
}

function entries(notificationsPage: NotificationsPage) {
  return {
    bookmark: notificationsPage.entryByText(/bookmarked/),
    comment: notificationsPage.entryByText(/\bcommented\b/),
    reply: notificationsPage.entryByText('replied to your comment'),
  };
}

function delayedCount() {
  const pending = Promise.withResolvers<void>();
  const release = Promise.withResolvers<void>();
  const setup = async (page: Page) => {
    await page.route(
      (url) => url.pathname === '/api/notifications/unread-count',
      async (route) => {
        const response = await route.fetch();
        pending.resolve();
        await release.promise;
        await route.fulfill({ response });
      },
    );
  };

  return { setup, pending: pending.promise, release: release.resolve };
}

test.describe('Notification filters', () => {
  let mixed: Account;

  test.beforeAll(async () => {
    mixed = await seedMixed();
  });

  test('shows notifications while the unread count is pending', async ({
    browser,
  }) => {
    const count = delayedCount();
    await withFiltersPage(
      browser,
      mixed,
      async (notificationsPage, _page, main) => {
        expect(main).toContain('aria-label="Open post"');
        await count.pending;
        const { reply } = entries(notificationsPage);
        await expect.soft(reply).toBeVisible();
        count.release();
        await expect(notificationsPage.unreadSubtitle).toHaveText('3 unread');
        await expect(reply).toBeVisible();
      },
      count.setup,
    );
  });

  test('shows a delayed unread count even when the selected filter fails', async ({
    browser,
  }) => {
    const count = delayedCount();
    await withFiltersPage(
      browser,
      mixed,
      async (notificationsPage, page) => {
        await count.pending;
        await page.route(
          (url) => url.pathname === '/api/notifications',
          (route) => route.fulfill({ status: 503, json: {} }),
          { times: 1 },
        );
        await notificationsPage.selectFilter('Comments');
        const retry = page.getByRole('button', { name: 'Retry' });
        await expect(retry).toBeVisible();
        count.release();
        await expect(notificationsPage.unreadSubtitle).toHaveText('3 unread');
        await expect(retry).toBeVisible();
      },
      count.setup,
    );
  });

  test('shows the unread count while a new filter is still pending', async ({
    browser,
  }) => {
    const count = delayedCount();
    await withFiltersPage(
      browser,
      mixed,
      async (notificationsPage, page) => {
        await count.pending;
        const held = Promise.withResolvers<Route>();
        await page.route(
          (url) => url.pathname === '/api/notifications',
          held.resolve,
          { times: 1 },
        );
        await notificationsPage.filterChip('Comments').click();
        const request = await held.promise;
        count.release();
        await expect(notificationsPage.unreadSubtitle).toHaveText('3 unread');
        await request.fulfill({ response: await request.fetch() });
        await expect(entries(notificationsPage).bookmark).toHaveCount(0);
        await expect(entries(notificationsPage).comment).toBeVisible();
      },
      count.setup,
    );
  });

  test('narrows the list per chip and restores everything under All', async ({
    browser,
  }) => {
    await withFiltersPage(browser, mixed, async (notificationsPage, page) => {
      const errors = collectPageErrors(page);
      const failed: string[] = [];
      page.on('response', (response) => {
        const url = new URL(response.url());
        if (url.pathname.endsWith('/notifications') && !response.ok()) {
          failed.push(`${response.status()} ${url.search}`);
        }
      });
      const { bookmark, comment, reply } = entries(notificationsPage);

      await expect(notificationsPage.filterGroup).toBeVisible();
      await expect(notificationsPage.filterGroup.getByRole('radio')).toHaveText(
        [...CHIPS],
      );
      await expectOnlySelected(notificationsPage, 'All');
      await expect(notificationsPage.unreadSubtitle).toHaveText('3 unread');

      const bookmarkQuery = await notificationsPage.selectFilter('Bookmarks');
      expect(bookmarkQuery.get('type')).toBe('added_to_bookmarks');
      expect(bookmarkQuery.get('page')).toBe('1');
      expect(bookmarkQuery.has('unread')).toBe(false);
      await expectOnlySelected(notificationsPage, 'Bookmarks');
      await expect(bookmark).toHaveCount(1);
      await expect(comment).toHaveCount(0);
      await expect(reply).toHaveCount(0);

      const replyQuery = await notificationsPage.selectFilter('Replies');
      expect(replyQuery.get('type')).toBe('comment_reply');
      await expectOnlySelected(notificationsPage, 'Replies');
      await expect(reply).toHaveCount(1);
      await expect(bookmark).toHaveCount(0);
      await expect(comment).toHaveCount(0);

      const commentQuery = await notificationsPage.selectFilter('Comments');
      expect(commentQuery.get('type')).toBe('comment');
      await expect(comment).toHaveCount(1);
      await expect(comment.getByText('a plain comment')).toBeVisible();
      await expect(bookmark).toHaveCount(0);
      await expect(reply).toHaveCount(0);
      await expect(notificationsPage.unreadSubtitle).toHaveText('3 unread');

      const allQuery = await notificationsPage.selectFilter('All');
      expect(allQuery.has('type')).toBe(false);
      expect(allQuery.has('unread')).toBe(false);
      await expectOnlySelected(notificationsPage, 'All');
      await expect(bookmark).toHaveCount(1);
      await expect(comment).toHaveCount(1);
      await expect(reply).toHaveCount(1);
      await expect(page.getByText('Today', { exact: true })).toBeVisible();

      expect(errors).toEqual([]);
      expect(failed).toEqual([]);
    });
  });

  test('ignores a click on the already selected chip', async ({ browser }) => {
    await withFiltersPage(browser, mixed, async (notificationsPage, page) => {
      await notificationsPage.selectFilter('Comments');
      const listedTypes: Array<string | null> = [];
      page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.pathname.endsWith('/notifications')) {
          listedTypes.push(url.searchParams.get('type'));
        }
      });

      await notificationsPage.filterChip('Comments').click();
      await expect(entries(notificationsPage).comment).toHaveCount(1);
      await expectOnlySelected(notificationsPage, 'Comments');

      await notificationsPage.selectFilter('Replies');

      expect(listedTypes).toEqual(['comment_reply']);
    });
  });

  test('Tab visits only the selected filter and arrows change it', async ({
    browser,
  }) => {
    await withFiltersPage(browser, mixed, async (notificationsPage, page) => {
      const allChip = notificationsPage.filterChip('All');
      const unreadChip = notificationsPage.filterChip('Unread');

      await allChip.focus();
      await page.keyboard.press('Tab');
      const focused = notificationsPage.filterGroup.locator(':focus');
      await expect(focused).toHaveCount(0);
      await page.keyboard.press('Shift+Tab');
      await expect(allChip).toBeFocused();

      const listedUnread = page.waitForResponse(
        (response) =>
          new URL(response.url()).searchParams.get('unread') === 'true',
      );
      await page.keyboard.press('ArrowRight');
      await listedUnread;

      await expectOnlySelected(notificationsPage, 'Unread');
      await expect(unreadChip).toBeFocused();
      await expect(unreadChip).not.toHaveCSS('box-shadow', 'none');
      await page.keyboard.press('Shift+Tab');
      await expect(focused).toHaveCount(0);
      await page.keyboard.press('Tab');
      await expect(unreadChip).toBeFocused();
    });
  });

  test('drops a stale response when the chip changes mid-flight', async ({
    browser,
  }) => {
    await withFiltersPage(browser, mixed, async (notificationsPage, page) => {
      await expect(notificationsPage.unreadSubtitle).toHaveText('3 unread');

      const staleGate = Promise.withResolvers<void>();
      await page.route(
        /\/notifications\?.*type=added_to_bookmarks/,
        async (route) => {
          await staleGate.promise;
          await route.continue();
        },
      );
      const { bookmark, comment, reply } = entries(notificationsPage);

      const staleLanded = page.waitForResponse(
        (response) =>
          new URL(response.url()).searchParams.get('type') ===
          'added_to_bookmarks',
      );

      await notificationsPage.filterChip('Bookmarks').click();
      await expect(comment).toHaveCount(0);
      await expect(reply).toHaveCount(0);

      await notificationsPage.selectFilter('Replies');
      staleGate.resolve();
      const stale = await staleLanded;
      await stale.finished();

      await expectOnlySelected(notificationsPage, 'Replies');
      await expect(reply).toHaveCount(1);
      await expect(bookmark).toHaveCount(0);
    });
  });

  test('keeps the unread count global and hides entries read before filtering', async ({
    browser,
  }) => {
    const owner = await seedMixed();

    await withFiltersPage(browser, owner, async (notificationsPage) => {
      const { bookmark, comment, reply } = entries(notificationsPage);

      await comment.hover();
      await notificationsPage.markReadButton(comment).click();
      await expect(notificationsPage.unreadSubtitle).toHaveText('2 unread');

      const query = await notificationsPage.selectFilter('Unread');
      expect(query.get('unread')).toBe('true');
      expect(query.has('type')).toBe(false);
      await expect(comment).toHaveCount(0);
      await expect(bookmark).toHaveCount(1);
      await expect(reply).toHaveCount(1);
      await expect(notificationsPage.markReadButtons).toHaveCount(2);

      for (const label of ['Bookmarks', 'Replies', 'All'] as const) {
        await notificationsPage.selectFilter(label);
        await expect(notificationsPage.unreadSubtitle).toHaveText('2 unread');
      }
    });
  });

  test('marks everything read under Unread and empties the filter on reload', async ({
    browser,
  }) => {
    const owner = await seedMixed();

    await withFiltersPage(browser, owner, async (notificationsPage, page) => {
      const { bookmark, comment, reply } = entries(notificationsPage);
      await notificationsPage.selectFilter('Unread');

      const markedAll = page.waitForRequest((request) =>
        request.url().includes('/notifications/mark-all-read'),
      );
      await notificationsPage.markAllReadButton.click();
      expect(new URL((await markedAll).url()).search).toBe('');

      await expect(notificationsPage.unreadSubtitle).toHaveCount(0);
      await expect(notificationsPage.markAllReadButton).toHaveCount(0);
      await expect(notificationsPage.markReadButtons).toHaveCount(0);
      await expect(bookmark).toHaveCount(1);

      await notificationsPage.selectFilter('All');
      await expect(bookmark).toHaveCount(1);
      await expect(comment).toHaveCount(1);
      await expect(reply).toHaveCount(1);
      await expect(notificationsPage.markReadButtons).toHaveCount(0);

      await notificationsPage.selectFilter('Unread');
      await expect(notificationsPage.filteredEmptyHeading).toBeVisible();
      await expect(notificationsPage.filterGroup).toBeVisible();
    });
  });

  test('shows an empty filter state and keeps the chips usable', async ({
    browser,
  }) => {
    const owner = unique('filter-bookmarks-only');
    const ownerApi = await provisionUser(owner);
    const readerApi = await provisionUser(unique('filter-reader'));
    const imageId = await ownerApi.content.uploadImage({ isPublic: true });
    await readerApi.content.bookmarkImage(imageId);

    await withFiltersPage(browser, owner, async (notificationsPage) => {
      const { bookmark } = entries(notificationsPage);

      for (const label of ['Replies', 'Comments'] as const) {
        await notificationsPage.selectFilter(label);
        await expect(notificationsPage.filteredEmptyHeading).toBeVisible();
        await expect(notificationsPage.filteredEmptyStatus).toHaveCount(1);
        await expect(notificationsPage.emptyHeading).toHaveCount(0);
        await expect(bookmark).toHaveCount(0);
        await expect(notificationsPage.loadMoreButton).toHaveCount(0);
        await expectOnlySelected(notificationsPage, label);
      }

      await notificationsPage.selectFilter('All');
      await expect(bookmark).toHaveCount(1);
      await expect(notificationsPage.filteredEmptyHeading).toHaveCount(0);
    });
  });

  test('hides the chips for a user without notifications', async ({
    browser,
  }) => {
    const owner = unique('filter-empty');
    await provisionUser(owner);
    const context = await signInContext(browser, owner);

    try {
      const notificationsPage = new NotificationsPage(await context.newPage());
      await notificationsPage.goto();
      await expect(notificationsPage.emptyHeading).toBeVisible();
      await expect(notificationsPage.filterGroup).toHaveCount(0);
    } finally {
      await context.close();
    }
  });

  async function paged() {
    const owner = unique('filter-paged');
    const ownerApi = await provisionUser(owner);
    const commenterApi = await provisionUser(unique('filter-commenter'));
    const readerApi = await provisionUser(unique('filter-reader'));
    const commentedImage = await ownerApi.content.uploadImage({
      isPublic: true,
    });
    const bookmarkedImage = await ownerApi.content.uploadImage({
      isPublic: true,
    });

    const limits = { page: 50, comments: 52 } as const;
    for (let index = 1; index <= limits.comments; index++) {
      if (index === limits.comments - limits.page + 1) {
        await tick(ownerApi);
        await readerApi.content.bookmarkImage(bookmarkedImage);
        await tick(ownerApi);
      }
      await commenterApi.content.createComment(
        commentedImage,
        `c-${String(index).padStart(2, '0')}`,
      );
    }

    return { owner, unread: `${limits.comments + 1} unread` };
  }

  test('marking all read covers an older page already in flight', async ({
    browser,
  }) => {
    const { owner, unread } = await paged();
    await withFiltersPage(browser, owner, async (timeline, page) => {
      await expect(timeline.unreadSubtitle).toHaveText(unread);
      const { bookmark } = entries(timeline);
      await expect(bookmark).toHaveCount(0);
      const pending = Promise.withResolvers<Route>();
      await page.route(
        (url) =>
          url.pathname === '/api/notifications' &&
          url.searchParams.get('page') === '2',
        pending.resolve,
        { times: 1 },
      );
      await timeline.loadMoreButton.click();
      const route = await pending.promise;
      const older = await route.fetch();
      expect(older.ok()).toBe(true);

      const marked = page.waitForResponse('**/api/notifications/mark-all-read');
      await timeline.markAllReadButton.click();
      expect((await marked).ok()).toBe(true);
      await expect(timeline.unreadSubtitle).toBeHidden();
      await route.fulfill({ response: older });
      await expect(bookmark).toBeVisible();
      await expect(timeline.markReadButtons).toHaveCount(0);
      await expect(timeline.markAllReadButton).toBeHidden();
    });
  });

  test('pages within the filtered set', async ({ browser }) => {
    const { owner, unread } = await paged();
    await withFiltersPage(browser, owner, async (notificationsPage) => {
      const { bookmark } = entries(notificationsPage);

      await notificationsPage.selectFilter('Bookmarks');
      await expect(bookmark).toHaveCount(1);
      await expect(notificationsPage.loadMoreButton).toHaveCount(0);

      const firstPage = await notificationsPage.selectFilter('Comments');
      expect(firstPage.get('page')).toBe('1');
      await expect(notificationsPage.loadMoreButton).toBeVisible();

      const listed = notificationsPage.waitForList();
      await notificationsPage.loadMoreButton.click();
      const secondPage = new URL((await listed).url()).searchParams;
      expect(secondPage.get('page')).toBe('2');
      expect(secondPage.get('type')).toBe('comment');
      await expect(notificationsPage.loadMoreButton).toHaveCount(0);
      await expect(bookmark).toHaveCount(0);

      const allQuery = await notificationsPage.selectFilter('All');
      expect(allQuery.get('page')).toBe('1');
      expect(allQuery.has('type')).toBe(false);
      await expect(notificationsPage.loadMoreButton).toBeVisible();

      await notificationsPage.selectFilter('Unread');
      await expect(bookmark).toHaveCount(0);
      await expect(notificationsPage.unreadSubtitle).toHaveText(unread);
      const read = notificationsPage.markReadButtons.first();
      await read.press('Enter');
      await expect(notificationsPage.unreadSubtitle).not.toHaveText(unread);
      await notificationsPage.loadMoreButton.click();
      await expect(bookmark).toBeVisible();
    });
  });
});
