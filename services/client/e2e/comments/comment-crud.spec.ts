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
