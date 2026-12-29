import { expect, test } from '@e2e/fixtures/auth.fixture';
import { SseRecorder, isAdded, isRemoved } from '@e2e/helpers/SseRecorder';
import { topic } from '@e2e/helpers/explore';
import type { ExplorePage } from '@e2e/pages/ExplorePage';
import type { LayoutControls } from '@e2e/pages/LayoutControls';
import { openers } from '@e2e/pages/MediaFeedPage';

const limits = { burst: 3 } as const;
const timing = { feed: 15000 } as const;

async function watch(explore: ExplorePage, controls: LayoutControls) {
  await controls.setSettingCookie(
    'explore',
    JSON.stringify({ viewMode: 'list' }),
  );
  await explore.open();
  await expect(explore.listRows.first()).toBeVisible();
  const recorder = new SseRecorder(explore.page);
  await recorder.subscribe(topic);
  return recorder;
}

async function leads(explore: ExplorePage, ids: string[]) {
  await expect
    .poll(async () => (await explore.rowIds()).slice(0, ids.length), {
      timeout: timing.feed,
    })
    .toEqual(ids);
}

test.describe(
  'Explore while images are published',
  { tag: ['@serial', '@sc-1713'] },
  () => {
    for (const viewer of [
      { label: 'guest', tag: '@anonymous' },
      { label: 'signed-in viewer', tag: '@authenticated' },
    ]) {
      test(
        `a ${viewer.label} sees an earlier upload come to the top and leave without reload`,
        { tag: viewer.tag },
        async ({ page, actor, settingsApi, explorePage, layoutControls }) => {
          await settingsApi.set('access', { allowUnauthenticatedAccess: true });
          const owner = await actor('owner');
          const earlier = await owner.content.uploadImage({ isPublic: false });
          const [older, newer] = [
            await owner.content.uploadImage({ isPublic: true }),
            await owner.content.uploadImage({ isPublic: true }),
          ];
          const stream = await watch(explorePage, layoutControls);
          await leads(explorePage, [newer, older]);
          const loads: string[] = [];
          page.on('load', () => loads.push(page.url()));

          await owner.content.setMediaVisibility([earlier], true);
          await stream.waitForEvent(topic, isAdded(earlier));
          await leads(explorePage, [earlier, newer, older]);

          await owner.content.setMediaVisibility([earlier], false);
          await expect(explorePage.rowFor(earlier)).toHaveCount(0);
          await leads(explorePage, [newer, older]);

          await owner.content.setMediaVisibility([older], false);
          await expect(explorePage.rowFor(older)).toHaveCount(0);
          await owner.content.setMediaVisibility([older], true);
          await leads(explorePage, [older, newer]);

          await owner.content.deleteImage(older);
          await expect(explorePage.rowFor(older)).toHaveCount(0);
          await leads(explorePage, [newer]);
          expect(loads).toEqual([]);
        },
      );
    }

    test(
      'images published in one call appear in the order of a fresh load',
      { tag: '@anonymous' },
      async ({ actor, explorePage, layoutControls }) => {
        const owner = await actor('owner');
        const newest = await owner.content.uploadImage({ isPublic: true });
        const ids: string[] = [];
        for (let index = 0; index < limits.burst; index++) {
          ids.push(await owner.content.uploadImage({ isPublic: false }));
        }
        const stream = await watch(explorePage, layoutControls);
        await leads(explorePage, [newest]);

        await owner.content.setMediaVisibility(ids, true);
        for (const id of ids) {
          await stream.waitForEvent(topic, isAdded(id));
        }

        const fresh = await owner.content.publicIds(limits.burst + 1);
        expect(fresh.toSorted()).toEqual([...ids, newest].toSorted());
        await leads(explorePage, fresh);

        await owner.content.setMediaVisibility(ids, false);
        for (const id of ids) {
          await stream.waitForEvent(topic, isRemoved(id));
        }
        await leads(explorePage, [newest]);
      },
    );

    test(
      'the viewer steps over a collection published between two images',
      { tag: '@anonymous' },
      async ({ actor, explorePage, layoutControls }) => {
        const owner = await actor('owner');
        await owner.content.uploadImage({ isPublic: true });
        const [older, newer] = [
          await owner.content.uploadImage({ isPublic: false }),
          await owner.content.uploadImage({ isPublic: false }),
        ];
        const collection = await owner.content.createCollection({
          name: 'Between two images',
        });
        const stream = await watch(explorePage, layoutControls);

        try {
          for (const id of [older, collection, newer]) {
            await owner.content.setMediaVisibility([id], true);
            await stream.waitForEvent(topic, isAdded(id));
          }
          await expect(explorePage.rowFor(older)).toBeVisible();
          await expect(explorePage.rowFor(newer)).toBeVisible();

          await openers(explorePage.rowFor(newer)).click();
          await expect.poll(() => explorePage.currentPost()).toBe(newer);
          await explorePage.nextItem();
          await expect.poll(() => explorePage.currentPost()).toBe(older);
          await explorePage.prevItem();
          await expect.poll(() => explorePage.currentPost()).toBe(newer);
        } finally {
          await owner.content.setMediaVisibility([collection], false);
        }
      },
    );
  },
);
