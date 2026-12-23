import type { Locator } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { SseRecorder } from '../helpers/SseRecorder';
import { CommentSection } from '../pages/CommentSection';

const FEED_TOPIC = 'public-feed';
const FEED_DELIVERY_TIMEOUT = 30_000;

test.describe('Comment CRUD', () => {
  test('owner posts a comment from the form and it survives a reload', async ({
    api,
    explorePage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const content = `Owner comment ${Date.now()}`;

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();

    const comments = new CommentSection(explorePage.page, imageId);
    await comments.waitForLoaded();

    const created = await comments.post(content);
    expect(created.ok()).toBe(true);

    await expect(comments.row(content)).toBeVisible();
    await expect(comments.input).toHaveValue('');

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await comments.waitForLoaded();

    await expect(comments.row(content)).toBeVisible();
  });

  test('owner edits their own comment and the new text persists', async ({
    api,
    explorePage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const stamp = Date.now();
    const original = `Original comment ${stamp}`;
    const updated = `Rewritten comment ${stamp}`;

    await api.content.createComment(imageId, original);

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();

    const comments = new CommentSection(explorePage.page, imageId);
    await comments.waitForLoaded();
    await expect(comments.row(original)).toBeVisible();

    const saved = await comments.edit(original, updated);
    expect(saved.ok()).toBe(true);

    await expect(comments.row(updated)).toBeVisible();
    await expect(comments.root.getByText(original)).toHaveCount(0);

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await comments.waitForLoaded();

    await expect(comments.row(updated)).toBeVisible();
    await expect(comments.row(updated).getByText('(edited)')).toBeVisible();
    await expect(comments.root.getByText(original)).toHaveCount(0);
  });

  test('typed markup stays text and only bold, italic and hashtags are formatted', async ({
    api,
    page,
    explorePage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const image = `<img src=x onerror="document.title = 'injected'">`;
    const typed = `Don't <b>x</b> **bold** *it* #tag &lt; 5 * 3 #size 4 * 2 ${image}`;
    const shown = `Don't <b>x</b> bold it #tag &lt; 5 * 3 #size 4 * 2 ${image}`;
    const expectFormatted = async (scope: Locator, text: string) => {
      await expect(scope).toContainText(text);
      await expect(scope.locator('strong')).toHaveText('bold');
      await expect(scope.locator('em')).toHaveText('it');
      await expect(scope.locator('b, img[src="x"]')).toHaveCount(0);
      await expect(page).not.toHaveTitle('injected');
    };

    await page.route(
      (url) => url.pathname === '/sse',
      (route) => route.abort(),
    );
    await page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();
    const comments = new CommentSection(page, imageId);
    await comments.waitForLoaded();

    const created = await comments.post(typed);
    expect(created.ok()).toBe(true);
    const row = comments.row(shown);
    const expectHashtags = async () => {
      for (const name of ['#tag', '#size']) {
        await expect(
          row.getByRole('button', { name, exact: true }),
        ).toBeVisible();
      }
    };
    await expectFormatted(row, shown);
    await expectHashtags();

    const saved = await comments.edit(shown, `${typed} again`);
    expect(saved.ok()).toBe(true);
    await expect(comments.row('(edited)')).toBeVisible();
    await expectFormatted(row, `${shown} again`);
    await expectHashtags();

    await comments.startEdit(shown);
    await expect(comments.editInput).toHaveValue(`${typed} again`);

    await page.reload();
    await comments.waitForLoaded();
    await expectFormatted(row, `${shown} again`);
    await expectHashtags();

    await comments.startReply(shown);
    await expectFormatted(comments.replyPreview, `${shown} again`);
  });

  test('nested bold and italic text is formatted without stray asterisks', async ({
    api,
    page,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const typed = [
      '***both***',
      '**C# rocks**',
      '**a *b* c**',
      '*d **e** f*',
      '* **Fix**: the bug',
      '2 * **3** = 6',
    ].join('\n');
    const shown = [
      'both',
      'C# rocks',
      'a b c',
      'd e f',
      '* Fix: the bug',
      '2 * 3 = 6',
    ].join('\n');
    await api.content.createComment(imageId, typed);

    await page.goto(`/explore?post=${imageId}`);
    const comments = new CommentSection(page, imageId);
    await comments.waitForLoaded();

    const text = comments.row('C# rocks').locator('p.whitespace-pre-wrap');
    await expect.poll(() => text.textContent()).toBe(shown);
    await expect(text.locator('strong')).toHaveText([
      'both',
      'C# rocks',
      'a b c',
      'e',
      'Fix',
      '3',
    ]);
    await expect(text.locator('em')).toHaveText(['both', 'b', 'd e f']);
    await expect(text.locator('strong em')).toHaveText(['both', 'b']);
    await expect(text.locator('em strong')).toHaveText(['e']);
  });

  test('keeps the selected post and comment edit draft when another public image arrives', async ({
    api,
    actor,
    explorePage,
  }) => {
    const uploader = await actor('live-feed-uploader');
    const imageId = await api.content.uploadImage({ isPublic: true });
    const original = `Original comment ${Date.now()}`;
    const draft = `Unsaved draft ${Date.now()}`;
    await api.content.createComment(imageId, original);

    const page = explorePage.page;
    const subscribed = page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname === '/sse' &&
        new URL(response.url()).searchParams.get('topic') === FEED_TOPIC,
    );
    await page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();
    expect((await subscribed).status()).toBe(200);

    const sse = new SseRecorder(page);
    await sse.subscribe(FEED_TOPIC);

    const comments = new CommentSection(page, imageId);
    await comments.waitForLoaded();
    await comments.startEdit(original);
    await comments.editInput.fill(draft);

    const addedId = await uploader.content.uploadImage({ isPublic: true });
    await sse.waitForEvent(
      FEED_TOPIC,
      (event) => event.event === 'image_added' && event.image?.id === addedId,
      FEED_DELIVERY_TIMEOUT,
    );
    await expect(explorePage.cardFor(addedId)).toBeAttached();

    await expect(comments.editInput).toHaveValue(draft);
    await expect(comments.root).toBeInViewport();
    expect(explorePage.currentPost()).toBe(imageId);
  });

  test('owner can retry deleting a comment from the same confirmation', async ({
    api,
    explorePage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const content = `Doomed comment ${Date.now()}`;

    const id = await api.content.createComment(imageId, content);

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();

    const comments = new CommentSection(explorePage.page, imageId);
    await comments.waitForLoaded();
    await expect(comments.row(content)).toBeVisible();

    const endpoint = `**/api/comment/${id}`;
    await explorePage.page.route(
      endpoint,
      (route) =>
        route.fulfill({
          status: 503,
          json: { message: 'Temporary comment failure' },
        }),
      { times: 1 },
    );
    const failed = await comments.deleteComment(content);
    expect(failed.status()).toBe(503);
    await expect(comments.row(content)).toBeVisible();
    const confirm = comments.menu.getByRole('button', {
      name: 'Delete',
      exact: true,
    });
    await expect(confirm).toBeEnabled();

    const retry = explorePage.page.waitForResponse(endpoint);
    await confirm.click();
    const removed = await retry;
    expect(removed.ok()).toBe(true);

    await expect(confirm).toBeHidden();
    await expect(comments.root.getByText(content)).toHaveCount(0);
    await expect(comments.deletedNotice).toBeVisible();

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await comments.waitForLoaded();

    await expect(comments.root.getByText(content)).toHaveCount(0);
  });

  test('non-owner sees the comment without edit or delete controls and can still post', async ({
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const stamp = Date.now();
    const ownerComment = `Owner comment ${stamp}`;
    const nonOwnerComment = `Non owner comment ${stamp}`;

    await owner.content.createComment(imageId, ownerComment);

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();

    const comments = new CommentSection(explorePage.page, imageId);
    await comments.waitForLoaded();

    await expect(comments.row(ownerComment)).toBeVisible();
    await expect(comments.actionsTrigger(ownerComment)).toHaveCount(0);

    const created = await comments.post(nonOwnerComment);
    expect(created.ok()).toBe(true);

    await expect(comments.row(nonOwnerComment)).toBeVisible();
    await expect(comments.actionsTrigger(nonOwnerComment)).toBeVisible();
  });
  test('rejects an over-long comment with a toast and keeps the draft', async ({
    api,
    explorePage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const content = 'x'.repeat(2001);

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();

    const comments = new CommentSection(explorePage.page, imageId);
    await comments.waitForLoaded();

    const created = await comments.post(content);
    expect(created.ok()).toBe(false);

    await expect(comments.toastMessages()).toHaveText([
      'This value is too long. It should have 2000 characters or less.',
    ]);
    await expect(comments.input).toHaveValue(content);
  });

  test('rejects an over-long edit with a toast and keeps the original', async ({
    api,
    explorePage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const original = `Short comment ${Date.now()}`;

    await api.content.createComment(imageId, original);

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await expect(explorePage.viewer).toBeVisible();

    const comments = new CommentSection(explorePage.page, imageId);
    await comments.waitForLoaded();
    await expect(comments.row(original)).toBeVisible();

    const saved = await comments.edit(original, 'y'.repeat(2001));
    expect(saved.ok()).toBe(false);

    await expect(comments.toastMessages()).toHaveText([
      'This value is too long. It should have 2000 characters or less.',
    ]);

    await explorePage.page.goto(`/explore?post=${imageId}`);
    await comments.waitForLoaded();
    await expect(comments.row(original)).toBeVisible();
  });
});
