import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { captureListingRequests } from '../helpers/listingRequests';
import { CommentSection } from '../pages/CommentSection';
import { openers } from '../pages/MediaFeedPage';

function subscription(page: Page, imageId: string) {
  return page.waitForResponse((response) => {
    const url = new URL(response.url());
    return (
      url.pathname === '/sse' &&
      url.searchParams.get('topic') === `comments/image/${imageId}`
    );
  });
}

test.describe('Live comment UI', () => {
  test('a rejected submission from the previous image cannot report an error or clear the active draft', async ({
    api,
    page,
    explorePage,
  }) => {
    const first = await api.content.uploadImage({ isPublic: true });
    const second = await api.content.uploadImage({ isPublic: true });
    const { displayName } = (await api.users.getMe()).data;
    const held = Promise.withResolvers<void>();
    const path = `/api/image/${first}/comments`;
    await page.route(
      (url) => url.pathname === path,
      async (route) => {
        if (route.request().method() !== 'POST') return route.continue();
        await held.promise;
        await route.fulfill({
          status: 503,
          json: { message: 'Previous image failure' },
        });
      },
    );
    try {
      await page.goto(
        `/explore?search=${encodeURIComponent(displayName)}&searchBy=user&post=${first}`,
      );
      const old = new CommentSection(page, first);
      await old.waitForLoaded();
      await old.input.fill('Pending comment');
      const submitted = page.waitForRequest(
        (request) =>
          new URL(request.url()).pathname === path &&
          request.method() === 'POST',
      );
      await old.input.press('Control+Enter');
      await submitted;
      await explorePage.closeViewer();
      await openers(explorePage.cardFor(second)).click();
      expect(explorePage.currentPost()).toBe(second);
      const current = new CommentSection(page, second);
      await current.waitForLoaded();
      await current.input.fill('Keep this draft');
      await page.evaluate(() => {
        const trace = document.createElement('output');
        trace.id = 'comment-feedback';
        trace.hidden = true;
        trace.dataset.seen = 'false';
        document.body.appendChild(trace);
        const observer = new MutationObserver(() => {
          if (trace.dataset.seen === 'true') return;
          if (
            document.querySelector(
              '[data-sonner-toast]:not([data-removed="true"])',
            )
          )
            trace.dataset.seen = 'true';
        });
        observer.observe(document.body, {
          childList: true,
          subtree: true,
          attributes: true,
        });
      });
      const completed = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname === path &&
          response.request().method() === 'POST',
      );
      held.resolve();
      await (await completed).finished();
      await current.input.press('End');
      await page.evaluate(
        () =>
          new Promise<void>((resolve) =>
            requestAnimationFrame(() => resolve()),
          ),
      );
      await expect(current.input).toHaveValue('Keep this draft');
      await expect(page.locator('#comment-feedback')).toHaveAttribute(
        'data-seen',
        'false',
      );
      await expect(
        page.locator('[data-sonner-toast]:not([data-removed="true"])'),
      ).toHaveCount(0);
      await page.route(
        (url) => url.pathname === `/api/image/${second}/comments`,
        (route) => {
          if (route.request().method() !== 'POST') return route.continue();
          return route.fulfill({
            status: 503,
            json: { message: 'Current image failure' },
          });
        },
      );
      const failed = await current.post('Keep this draft');
      await failed.finished();
      await expect(
        page.locator('[data-sonner-toast]:not([data-removed="true"])'),
      ).toBeVisible();
      await expect(current.input).toHaveValue('Keep this draft');
    } finally {
      held.resolve();
    }
  });

  test('recovers from a malformed comment listing without claiming the list is empty', async ({
    actor,
    page,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const content = 'Existing comment';
    await owner.content.createComment(imageId, content);
    await page.route(
      (url) => url.pathname === `/api/image/${imageId}/comments`,
      (route) => route.fulfill({ json: { data: [], meta: null } }),
      { times: 1 },
    );

    await page.goto(`/explore?post=${imageId}`);
    const comments = new CommentSection(page, imageId);
    const retry = comments.root.getByRole('button', { name: 'Refresh' });
    await expect(comments.root.getByRole('alert')).toHaveText(
      'Something went wrong',
    );
    await expect(comments.root.getByText('No comments yet')).toHaveCount(0);
    await retry.click();
    await expect(comments.row(content)).toBeVisible();
    await expect(retry).toHaveCount(0);
  });

  test('keeps earlier comments while retrying a malformed next page', async ({
    actor,
    page,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    await owner.content.createComment(imageId, 'First comment');
    await owner.content.createComment(imageId, 'Second comment');
    const path = `/api/image/${imageId}/comments`;
    const response = await page.request.get(path);
    expect(response.ok()).toBe(true);
    const { data, meta } = await response.json();
    const [first, second] = data;
    await page.route(
      (url) => url.pathname === path,
      (route) => {
        const url = new URL(route.request().url());
        const current = Number(url.searchParams.get('page'));
        return route.fulfill({
          json: {
            data: data.slice(current - 1, current),
            meta: { ...meta, page: current, size: 1 },
          },
        });
      },
    );
    await page.route(
      (url) => url.pathname === path && url.searchParams.get('page') === '2',
      (route) => route.fulfill({ json: { data: [], meta: null } }),
      { times: 1 },
    );

    await page.goto(`/explore?post=${imageId}`);
    const comments = new CommentSection(page, imageId);
    await expect(comments.row(first.content)).toBeVisible();
    await comments.root.getByRole('button', { name: '1 more comment' }).click();
    const retry = comments.root.getByRole('button', { name: 'Refresh' });
    await expect(retry).toBeVisible();
    await expect(comments.row(first.content)).toBeVisible();
    await retry.click();
    await expect(comments.row(second.content)).toBeVisible();
    await expect(comments.row(first.content)).toBeVisible();
    await expect(retry).toHaveCount(0);
  });

  test('ignores a malformed edit and renders the next live comment', async ({
    actor,
    page,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const original = 'Original comment';
    const marker = 'Next comment';
    await owner.content.createComment(imageId, original);
    const response = await page.request.get(`/api/image/${imageId}/comments`);
    expect(response.ok()).toBe(true);
    const [comment] = (await response.json()).data;
    const events = [
      {
        event: 'comment_edited',
        comment: { ...comment, editable: null, displayContent: 'Invalid edit' },
      },
      {
        event: 'comment_created',
        comment: {
          ...comment,
          id: crypto.randomUUID(),
          content: marker,
          displayContent: marker,
        },
      },
    ];
    await page.route(
      (url) =>
        url.pathname === '/sse' &&
        url.searchParams.get('topic') === `comments/image/${imageId}`,
      (route) =>
        route.fulfill({
          contentType: 'text/event-stream',
          body: events
            .map((event) => `data: ${JSON.stringify(event)}\n\n`)
            .join(''),
        }),
      { times: 1 },
    );

    await page.goto(`/explore?post=${imageId}`);
    const comments = new CommentSection(page, imageId);
    await expect(comments.row(marker)).toBeVisible();
    await expect(comments.row(original)).toBeVisible();
  });

  test('receives live comments after closing during the first load and reopening', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    const commenter = await actor('commenter');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    await owner.content.createComment(imageId, 'Original comment');
    const path = `/api/image/${imageId}/comments`;
    const comments = new CommentSection(page, imageId);
    const release = Promise.withResolvers<void>();
    await page.route(
      (url) => url.pathname === path,
      async (route) => {
        await release.promise;
        await route.continue();
      },
      { times: 1 },
    );

    const loading = page.waitForRequest(
      (request) => new URL(request.url()).pathname === path,
    );
    try {
      await page.goto(
        `/explore?search=${encodeURIComponent(displayName)}&searchBy=user&post=${imageId}`,
      );
      await loading;
      await explorePage.closeViewer();
      await expect(comments.root).toHaveCount(0);
    } finally {
      release.resolve();
    }

    const subscribed = subscription(page, imageId);
    const first = await (await loading).response();
    expect(first?.ok()).toBe(true);
    await first?.finished();
    await openers(explorePage.cardFor(imageId)).click();
    await expect(comments.row('Original comment')).toBeVisible();
    expect((await subscribed).status()).toBe(200);
    await commenter.content.createComment(imageId, 'Reopened comment');
    await expect(comments.row('Reopened comment')).toBeVisible();
  });

  test(
    'comment from another user appears in the open list without a refetch',
    { tag: '@sc-895' },
    async ({ actor, explorePage }) => {
      const owner = await actor('owner');
      const commenter = await actor('commenter');
      const imageId = await owner.content.uploadImage({ isPublic: true });
      const page = explorePage.page;
      const commentsPath = `/api/image/${imageId}/comments`;

      const subscribed = subscription(page, imageId);

      await page.goto(`/explore?post=${imageId}`);
      await expect(explorePage.viewer).toBeVisible();

      const comments = new CommentSection(page, imageId);
      await comments.waitForLoaded();

      expect((await subscribed).status()).toBe(200);

      const listRequests = captureListingRequests(page, commentsPath);
      const content = `Live comment ${Date.now()}`;

      await commenter.content.createComment(imageId, content);

      await expect(comments.row(content)).toBeVisible();
      expect(listRequests).toHaveLength(0);
    },
  );
});
