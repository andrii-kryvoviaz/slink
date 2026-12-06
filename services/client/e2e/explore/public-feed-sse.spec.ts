import { expect, test } from '../fixtures/auth.fixture';
import { type SseEvent, SseRecorder } from '../helpers/SseRecorder';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { ExplorePage } from '../pages/ExplorePage';

const TOPIC = 'public-feed';

const mentions =
  (...imageIds: string[]) =>
  (event: SseEvent) =>
    imageIds.includes(event.image?.id) || imageIds.includes(event.imageId);

const isAdded = (imageId: string) => (event: SseEvent) =>
  event.event === 'image_added' && event.image?.id === imageId;

const isRemoved = (imageId: string) => (event: SseEvent) =>
  event.event === 'image_removed' && event.imageId === imageId;

test.describe('Public feed SSE', () => {
  for (const viewer of [
    { label: 'anonymous grid', tag: '@anonymous', mode: 'grid' },
    { label: 'signed-in list', tag: '@authenticated', mode: 'list' },
  ]) {
    test(
      `renders public uploads and restores images made public again without reloading in ${viewer.label}`,
      { tag: viewer.tag },
      async ({ page, actor, explorePage, layoutControls }, testInfo) => {
        const owner = await actor('live-gallery');
        const existingId = await owner.content.uploadImage({ isPublic: true });
        await layoutControls.setSettingCookie(
          'explore',
          JSON.stringify({ viewMode: viewer.mode }),
        );
        await explorePage.goto();
        await expect(explorePage.mediaFor(existingId)).toBeVisible();
        const sse = new SseRecorder(page);
        await sse.subscribe(TOPIC);

        const imageId = await owner.content.uploadImage({ isPublic: true });
        const added = await sse.waitForEvent(TOPIC, isAdded(imageId));
        await testInfo.attach('image-added-event', {
          body: JSON.stringify(added, null, 2),
          contentType: 'application/json',
        });
        await expect(explorePage.mediaFor(imageId)).toBeVisible();
        await expect
          .poll(() =>
            explorePage
              .mediaFor(imageId)
              .evaluate((img: HTMLImageElement) => img.naturalWidth > 0),
          )
          .toBe(true);

        await owner.content.setMediaVisibility([imageId], false);
        await sse.waitForEvent(TOPIC, isRemoved(imageId));
        await expect(explorePage.mediaFor(imageId)).toHaveCount(0);

        await owner.content.setMediaVisibility([imageId], true);
        await expect(explorePage.mediaFor(imageId)).toBeVisible();
      },
    );
  }

  test(
    'anonymous subscriber receives public uploads and never non-public changes',
    { tag: ['@anonymous', '@sc-894'] },
    async ({ page, actor, explorePage }) => {
      const owner = await actor('owner');
      await explorePage.open();

      const sse = new SseRecorder(page);
      await sse.subscribe(TOPIC);

      const hiddenId = await owner.content.uploadImage({ isPublic: false });
      await owner.content.updateImage(hiddenId, {
        description: `Hidden edit ${Date.now()}`,
      });
      const deletedId = await owner.content.uploadImage({ isPublic: false });
      await owner.content.deleteImage(deletedId);

      const markerId = await owner.content.uploadImage({ isPublic: true });
      const added = await sse.waitForEvent(TOPIC, isAdded(markerId));
      expect(added.image.id).toBe(markerId);

      const leaked = (await sse.events(TOPIC)).filter(
        mentions(hiddenId, deletedId),
      );
      expect(leaked).toEqual([]);
    },
  );

  test(
    'going private removes the image without publishing private changes',
    { tag: ['@anonymous', '@sc-894'] },
    async ({ page, actor, explorePage }) => {
      const owner = await actor('owner');
      await explorePage.open();

      const sse = new SseRecorder(page);
      await sse.subscribe(TOPIC);

      const imageId = await owner.content.uploadImage({ isPublic: true });
      await sse.waitForEvent(TOPIC, isAdded(imageId));
      await expect(explorePage.mediaFor(imageId)).toBeVisible();

      await owner.content.setMediaVisibility([imageId], false);
      const removed = await sse.waitForEvent(TOPIC, isRemoved(imageId));
      expect(removed).toEqual({ event: 'image_removed', imageId });
      await expect(explorePage.mediaFor(imageId)).toHaveCount(0);

      await owner.content.updateImage(imageId, {
        description: `Private edit ${Date.now()}`,
      });
      const markerId = await owner.content.uploadImage({ isPublic: true });
      await sse.waitForEvent(TOPIC, isAdded(markerId));

      const events = await sse.events(TOPIC);
      const removedIndex = events.findIndex(isRemoved(imageId));
      const after = events.slice(removedIndex + 1).filter(mentions(imageId));
      for (const event of after) {
        expect(event).toEqual({ event: 'image_removed', imageId });
      }
      await expect(explorePage.mediaFor(imageId)).toHaveCount(0);
    },
  );

  for (const viewer of [
    { label: 'anonymous', tag: '@anonymous' },
    { label: 'signed-in', tag: '@authenticated' },
  ]) {
    test(
      `refuses unknown topics for ${viewer.label} viewers`,
      { tag: viewer.tag },
      async ({ page, explorePage }) => {
        await explorePage.open();
        const sse = new SseRecorder(page);

        for (const topic of ['*', 'unknown']) {
          expect(await sse.status(topic)).toBeGreaterThanOrEqual(400);
        }
      },
    );
  }
});

test.describe(
  'Public feed SSE without guest access',
  { tag: '@serial' },
  () => {
    test(
      'refuses anonymous subscribers and keeps signed-in subscribers',
      { tag: ['@anonymous', '@authenticated'] },
      async ({ page, browser, actor, settingsApi, explorePage }) => {
        await settingsApi.set('access', { allowUnauthenticatedAccess: false });
        const owner = await actor('owner');

        await explorePage.open();
        const anonymous = new SseRecorder(page);
        expect(await anonymous.status(TOPIC)).toBeGreaterThanOrEqual(400);

        const account = unique('viewer');
        await provisionUser(account);
        const context = await signInContext(browser, account);

        try {
          const viewerPage = await context.newPage();
          await new ExplorePage(viewerPage).open();
          const viewer = new SseRecorder(viewerPage);
          await viewer.subscribe(TOPIC);

          const imageId = await owner.content.uploadImage({ isPublic: true });
          await viewer.waitForEvent(TOPIC, isAdded(imageId));
        } finally {
          await context.close();
        }
      },
    );
  },
);
