import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { SseRecorder } from '../helpers/SseRecorder';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';

interface CommentEvent {
  event: string;
  commentId?: string;
  comment?: {
    id?: string;
    text?: string;
    author?: { displayName?: string };
    editable?: unknown;
  };
}

const topicFor = (imageId: string) => `comments/resource/${imageId}`;

async function subscribe(page: Page, imageId: string): Promise<SseRecorder> {
  await page.goto('/explore');

  const sse = new SseRecorder(page);
  await sse.subscribe(topicFor(imageId));

  return sse;
}

test.describe('Comment SSE authorization', () => {
  test(
    'anonymous viewer without access gets 404 on comments and is refused the stream',
    { tag: ['@anonymous', '@sc-893'] },
    async ({ page, actor }) => {
      const owner = await actor('owner');
      const imageId = await owner.content.uploadImage({ isPublic: false });

      await page.goto('/explore');

      const commentsResponse = await page.request.get(
        `/api/media/${imageId}/comments`,
      );
      expect(commentsResponse.status()).toBe(404);

      const anonymous = new SseRecorder(page);
      expect(await anonymous.status(topicFor(imageId))).toBeGreaterThanOrEqual(
        400,
      );
    },
  );

  test(
    'owner receives the created comment event',
    { tag: '@sc-893' },
    async ({ page, api }) => {
      const imageId = await api.content.uploadImage({ isPublic: false });
      const sse = await subscribe(page, imageId);

      const content = `Owner comment ${Date.now()}`;
      await api.content.createComment(imageId, content);

      const event = await sse.waitForEvent<CommentEvent>(
        topicFor(imageId),
        (received) => received.event === 'comment_created',
      );
      expect(await sse.events(topicFor(imageId))).toHaveLength(1);
      expect(event.comment?.id).toBeTruthy();
      expect(event.comment?.text).toBe(content);
      expect(event.comment?.author).toBeTruthy();
      expect(event.comment).toHaveProperty('editable');
    },
  );

  test(
    'owner is refused the retired image comment topic',
    { tag: '@sc-1222' },
    async ({ page, api }) => {
      const imageId = await api.content.uploadImage({ isPublic: false });
      await page.goto('/explore');

      const sse = new SseRecorder(page);

      expect(
        await sse.status(`comments/image/${imageId}`),
      ).toBeGreaterThanOrEqual(400);
    },
  );

  test(
    'anonymous collection share viewer receives comment events',
    { tag: ['@anonymous', '@sc-893'] },
    async ({ page, actor }) => {
      const owner = await actor('owner');
      const imageId = await owner.content.uploadImage({ isPublic: false });
      const collectionId = await owner.content.createCollection({
        name: `Shared collection ${Date.now()}`,
      });
      await owner.content.addMediaToCollection(collectionId, imageId);
      await owner.shares.publishCollectionShare(collectionId);

      await page.goto('/explore');

      await expect
        .poll(
          async () => {
            const response = await page.request.get(
              `/api/media/${imageId}/comments`,
            );
            return response.status();
          },
          { timeout: 15000 },
        )
        .toBe(200);

      const sse = new SseRecorder(page);
      await sse.subscribe(topicFor(imageId));

      const content = `Shared comment ${Date.now()}`;
      await owner.content.createComment(imageId, content);

      const event = await sse.waitForEvent<CommentEvent>(
        topicFor(imageId),
        (received) => received.event === 'comment_created',
      );
      expect(await sse.events(topicFor(imageId))).toHaveLength(1);
      expect(event.comment?.text).toBe(content);
    },
  );

  test(
    'owner receives the edited comment event',
    { tag: '@sc-893' },
    async ({ page, api }) => {
      const imageId = await api.content.uploadImage({ isPublic: false });
      const commentId = await api.content.createComment(
        imageId,
        `Before edit ${Date.now()}`,
      );
      const sse = await subscribe(page, imageId);

      const edited = `After edit ${Date.now()}`;
      await api.content.editComment(imageId, commentId, edited);

      const event = await sse.waitForEvent<CommentEvent>(
        topicFor(imageId),
        (received) =>
          received.event === 'comment_edited' &&
          received.comment?.id === commentId,
      );
      expect(event.comment?.text).toBe(edited);
    },
  );

  test(
    'owner receives the deleted comment event without a comment payload',
    { tag: '@sc-893' },
    async ({ page, api }) => {
      const imageId = await api.content.uploadImage({ isPublic: false });
      const commentId = await api.content.createComment(
        imageId,
        `To delete ${Date.now()}`,
      );
      const sse = await subscribe(page, imageId);

      await api.content.deleteComment(imageId, commentId);

      const event = await sse.waitForEvent<CommentEvent>(
        topicFor(imageId),
        (received) =>
          received.event === 'comment_deleted' &&
          received.commentId === commentId,
      );
      expect(event).not.toHaveProperty('comment');
    },
  );

  test(
    'logged-in nonOwner gets 404 on comments and is refused the stream',
    { tag: '@sc-893' },
    async ({ api, signIn }) => {
      const account = unique('nonowner');
      await provisionUser(account);
      const nonOwnerPage = await signIn(account);

      const imageId = await api.content.uploadImage({ isPublic: false });
      await nonOwnerPage.goto('/explore');

      const denied = await nonOwnerPage.request.get(
        `/api/media/${imageId}/comments`,
      );
      expect(denied.status()).toBe(404);

      const nonOwner = new SseRecorder(nonOwnerPage);
      expect(await nonOwner.status(topicFor(imageId))).toBeGreaterThanOrEqual(
        400,
      );
    },
  );
});
