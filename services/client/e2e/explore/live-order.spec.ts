import { expect, test } from '@e2e/fixtures/auth.fixture';
import { type SseEvent, SseRecorder, isAdded } from '@e2e/helpers/SseRecorder';
import type { ApiClient } from '@e2e/helpers/api';
import { container } from '@e2e/helpers/container';
import { items, topic } from '@e2e/helpers/explore';
import { captureListingRequests, sizes } from '@e2e/helpers/listingRequests';
import { slink } from '@e2e/helpers/slink';
import type { ExplorePage } from '@e2e/pages/ExplorePage';
import type { LayoutControls } from '@e2e/pages/LayoutControls';
import type { Route } from '@playwright/test';

const WORKER = '/run/service/feed';
const limits = { page: 12 } as const;
const timing = { feed: 15000, retry: 60000 } as const;

async function fill(owner: ApiClient) {
  for (let index = 0; index < limits.page + 2; index++) {
    await owner.content.uploadImage({ isPublic: true });
  }
  return owner.content.publicIds(limits.page);
}

async function list(controls: LayoutControls) {
  await controls.setSettingCookie(
    'explore',
    JSON.stringify({ viewMode: 'list' }),
  );
}

async function record(explore: ExplorePage) {
  const recorder = new SseRecorder(explore.page);
  await recorder.subscribe(topic);
  return recorder;
}

async function hold(explore: ExplorePage) {
  const held = Promise.withResolvers<Route>();
  await explore.page.route(
    (url) => url.pathname === '/sse' && url.searchParams.get('topic') === topic,
    (route) => held.resolve(route),
    { times: 1 },
  );
  await explore.goto();
  return held.promise;
}

async function deliver(held: Route, events: SseEvent[]) {
  await held.fulfill({
    contentType: 'text/event-stream',
    body: [
      `retry: ${timing.retry}\n\n`,
      ...events.map((event) => `data: ${JSON.stringify(event)}\n\n`),
    ].join(''),
  });
}

async function shows(explore: ExplorePage, ids: string[]) {
  await expect
    .poll(() => explore.rowIds(), { timeout: timing.feed })
    .toEqual(ids);
}

const workerUp = () => container('s6-svstat', '-o', 'up', WORKER);

test.describe(
  'Order of live rows on Explore',
  { tag: ['@serial', '@sc-1713'] },
  () => {
    test(
      'a collection and an image published together are listed in feed order',
      { tag: '@sc-1723' },
      async ({ page, actor, explorePage, layoutControls }) => {
        const owner = await actor('owner');
        const before = await fill(owner);
        const collection = await owner.content.createCollection({
          name: 'Listed between images',
        });
        await list(layoutControls);
        const held = await hold(explorePage);
        await shows(explorePage, before);
        const stream = await record(explorePage);

        try {
          await owner.content.setMediaVisibility([collection], true);
          const image = await owner.content.uploadImage({ isPublic: true });
          const events = [
            await stream.waitForEvent(topic, isAdded(collection)),
            await stream.waitForEvent(topic, isAdded(image)),
          ];
          const requests = captureListingRequests(page);

          await deliver(held, events);

          await shows(explorePage, [image, collection, ...before]);
          expect(Math.max(0, ...sizes(requests))).toBeLessThanOrEqual(
            limits.page,
          );
        } finally {
          await owner.content.setMediaVisibility([collection], false);
        }
      },
    );

    test('a catch-up keeps the last row when a newer one of the same second has a lower item id', async ({
      actor,
      explorePage,
      layoutControls,
    }) => {
      const owner = await actor('owner');
      const before = await fill(owner);
      const [newer, last] = before.slice(-2);
      const item = (id: string) => `resource_id = '${id}'`;
      slink(
        'dbal:run-sql',
        `UPDATE item SET uuid = 'f' || substr(uuid, 2) WHERE ${item(last)}`,
      );
      slink(
        'dbal:run-sql',
        `UPDATE item SET (added_at, position) = (
          SELECT substr(added_at, 1, 20) || printf('%06d', substr(added_at, 21) + 1), position + 0.000001
          FROM item WHERE ${item(last)}
        ) WHERE ${item(newer)}`,
      );
      expect(await owner.content.publicIds(limits.page)).toEqual(before);

      await list(layoutControls);
      const held = await hold(explorePage);
      await shows(explorePage, before);
      const stream = await record(explorePage);
      const added = await owner.content.uploadImage({ isPublic: true });
      await stream.waitForEvent(topic, isAdded(added));

      const requests = captureListingRequests(explorePage.page);
      await held.continue();
      await expect
        .poll(() => sizes(requests), { timeout: timing.feed })
        .toEqual([12, 12]);
      await shows(explorePage, [added, ...before]);
    });

    test('the loaded range is kept when its last row is published again and its event comes second', async ({
      actor,
      explorePage,
      layoutControls,
    }) => {
      const owner = await actor('owner');
      const before = await fill(owner);
      const [first, last] = [before[0], before[limits.page - 1]];
      await list(layoutControls);
      const held = await hold(explorePage);
      await shows(explorePage, before);
      const listed = await owner.content.itemIds(limits.page);
      const republished = (id: string) => (event: SseEvent) =>
        isAdded(id)(event) && event.item && !listed.includes(event.item.id);
      const stream = await record(explorePage);
      await owner.content.setMediaVisibility([first, last], false);
      await owner.content.setMediaVisibility([first], true);
      await owner.content.setMediaVisibility([last], true);
      const events = [
        await stream.waitForEvent(topic, republished(first)),
        await stream.waitForEvent(topic, republished(last)),
      ];
      const requests = captureListingRequests(explorePage.page);

      await deliver(held, events);

      await expect
        .poll(() => sizes(requests), { timeout: timing.feed })
        .toEqual([2, 11]);
      await shows(explorePage, [last, first, ...before.slice(1, -1)]);
    });

    test('loaded rows published again before their removal is sent move to the top', async ({
      page,
      actor,
      explorePage,
      layoutControls,
    }) => {
      const owner = await actor('owner');
      const before = await fill(owner);
      const [first, last] = [before[0], before[limits.page - 1]];
      await list(layoutControls);
      const synced = page.waitForResponse(
        (response) => new URL(response.url()).pathname === items,
        { timeout: timing.feed },
      );
      await explorePage.open();
      await (await synced).finished();
      await shows(explorePage, before);
      const stream = await record(explorePage);
      container('s6-svc', '-d', WORKER);

      try {
        await expect.poll(workerUp).toBe('false');
        await owner.content.setMediaVisibility([first, last], false);
        await owner.content.setMediaVisibility([first], true);
        await owner.content.setMediaVisibility([last], true);
      } finally {
        container('s6-svc', '-u', WORKER);
      }

      for (const id of [first, last]) {
        await stream.waitForEvent(
          topic,
          (event) =>
            event.event === 'resource_updated' && event.resource?.id === id,
        );
        await stream.waitForEvent(topic, isAdded(id));
      }
      await shows(explorePage, [last, first, ...before.slice(1, -1)]);

      await page
        .getByRole('button', { name: 'Load More', exact: true })
        .click();
      await expect
        .poll(async () => (await explorePage.rowIds()).length)
        .toBeGreaterThan(limits.page);
      const rows = await explorePage.rowIds();
      expect(rows).toEqual(await owner.content.publicIds(rows.length));
    });
  },
);
