import { expect, test } from '@e2e/fixtures/auth.fixture';
import {
  SseRecorder,
  isAdded,
  isRemoved,
  mentions,
} from '@e2e/helpers/SseRecorder';
import { unique } from '@e2e/helpers/accounts';
import type { ApiClient } from '@e2e/helpers/api';
import { topic as TOPIC, items } from '@e2e/helpers/explore';
import { type Gate, gate } from '@e2e/helpers/gate';
import { captureListingRequests, refresh } from '@e2e/helpers/listingRequests';
import { provisionUser } from '@e2e/helpers/provisioning';
import { beforeMount, initial } from '@e2e/helpers/ssr';
import { ExplorePage } from '@e2e/pages/ExplorePage';
import type { LayoutControls } from '@e2e/pages/LayoutControls';
import { openers } from '@e2e/pages/MediaFeedPage';
import type { Route } from '@playwright/test';

const limits = { page: 12, retries: 2, burst: 3, reads: 2 } as const;
const timing = { feed: 15000, settle: 1000, retry: 200 } as const;
const feed = (url: URL) =>
  url.pathname === '/sse' && url.searchParams.get('topic') === TOPIC;

async function thumbnail(explore: ExplorePage, imageId: string) {
  const image = explore.mediaFor(imageId);
  await expect(image).toHaveJSProperty('complete', true);
  expect(
    await image.evaluate((img: HTMLImageElement) => img.naturalWidth),
  ).toBeGreaterThan(0);
  await expect(image).toBeVisible();
}

async function connected(explore: ExplorePage) {
  const refreshed = explore.page.waitForResponse(
    (response) => {
      const url = new URL(response.url());
      return url.pathname === items && !url.searchParams.has('cursor');
    },
    { timeout: timing.feed },
  );
  await explore.open();
  const response = await refreshed;
  expect(response.ok()).toBe(true);
  await response.finished();
}

async function list(explore: ExplorePage, controls: LayoutControls) {
  await controls.setSettingCookie(
    'explore',
    JSON.stringify({ viewMode: 'list' }),
  );
  await connected(explore);
  await expect(explore.listRows).toHaveCount(limits.page);
  const recorder = new SseRecorder(explore.page);
  await recorder.subscribe(TOPIC);
  return recorder;
}

async function contiguous(
  explore: ExplorePage,
  owner: ApiClient,
  count: number,
) {
  const fresh = await owner.content.publicIds(count);
  await expect
    .poll(async () => (await explore.rowIds()).slice(0, fresh.length), {
      timeout: timing.feed,
    })
    .toEqual(fresh);
  const rows = await explore.rowIds();
  expect(rows).toEqual(await owner.content.publicIds(rows.length));
}

async function mark(owner: ApiClient, explore: ExplorePage, id: string) {
  const description = 'Published before the next snapshot';
  await owner.content.updateImage(id, { description });
  await expect(explore.rowFor(id)).toContainText(description);
}

async function whilePaging(explore: ExplorePage, update: () => Promise<void>) {
  const { page } = explore;
  const next = await gate(
    page,
    (url) =>
      url.pathname === items &&
      url.searchParams.has('cursor') &&
      url.searchParams.get('limit') === String(limits.page),
    'GET',
    { fetched: true },
  );
  await page.getByRole('button', { name: 'Load More' }).click();
  const route = await next.started;
  await update();
  const completed = page.waitForResponse(
    (result) => result.request() === route.request(),
  );
  next.release();
  await (await completed).finished();
}

async function seed(owner: ApiClient) {
  const uploaded = new Set<string>();
  for (let i = 0; i < limits.page + 3; i++) {
    uploaded.add(await owner.content.uploadImage({ isPublic: true }));
  }

  const ordered = await owner.content.publicIds(limits.page * 2);
  const owned = (id: string) => uploaded.has(id);
  const [marker, live, visible] = ordered.slice(0, limits.page).filter(owned);
  const [older, hidden] = ordered.slice(limits.page, -1).filter(owned);
  if (!marker || !live || !visible || !older || !hidden) {
    throw new Error('Expected uploads on both Explore pages');
  }

  return { marker, live, visible, older, hidden, ordered, owned };
}

test.describe('Public feed SSE', () => {
  test(
    'a failed bookmark reverts after an unfiltered SSE prepend',
    { tag: '@serial' },
    async ({ hold, actor, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      const { marker } = await seed(owner);
      const observer = await list(explorePage, layoutControls);
      const bookmark = explorePage
        .rowFor(marker)
        .locator('button[aria-pressed]');
      await expect(bookmark).toHaveAttribute('aria-pressed', 'false');
      const previous = await bookmark.textContent();
      const save = await hold(`**/api/media/${marker}/bookmark`, 'POST');

      await bookmark.click();
      await save.started;
      await expect(bookmark).toBeDisabled();
      const added = await owner.content.uploadImage({ isPublic: true });
      await observer.waitForEvent(TOPIC, isAdded(added));
      await expect(explorePage.rowFor(added)).toBeVisible();
      await expect(bookmark).toHaveAttribute('aria-pressed', 'true');
      save.release((route) =>
        route.fulfill({ status: 500, json: { message: 'Save failed' } }),
      );

      await expect(bookmark).toBeEnabled();
      await expect(bookmark).toHaveAttribute('aria-pressed', 'false');
      await expect(bookmark).toHaveText(previous ?? '');
    },
  );

  test(
    'shows an upload published between the server snapshot and hydration',
    { tag: '@serial' },
    async ({ page, actor, explorePage }) => {
      const owner = await actor('owner');
      const first = await owner.content.uploadImage({ isPublic: true });
      let added = '';
      await beforeMount(page, ExplorePage.URL, async () => {
        await expect(explorePage.cardFor(first)).toBeAttached();
        const observer = new SseRecorder(page);
        await observer.subscribe(TOPIC);
        added = await owner.content.uploadImage({ isPublic: true });
        await observer.waitForEvent(TOPIC, isAdded(added));
        expect(await owner.content.publicIds(limits.page)).toContain(added);
      });

      await expect(explorePage.cardFor(added)).toBeVisible();
    },
  );

  for (const overlap of [
    'full displacement',
    'partial overlap',
    'partial overlap with removal',
  ] as const) {
    test(
      `keeps the open post and loaded tail after ${overlap}`,
      { tag: '@serial' },
      async ({ hold, page, actor, explorePage, layoutControls }) => {
        const owner = await actor('owner');
        const { ordered, owned, hidden: outside } = await seed(owner);
        const hidden = ordered[limits.page - 1];
        if (overlap !== 'full displacement') {
          expect(owned(hidden)).toBe(true);
          await owner.content.setMediaVisibility([hidden], false);
        }
        await layoutControls.setSettingCookie(
          'explore',
          JSON.stringify({ viewMode: 'list' }),
        );
        const stream = await hold(feed, 'GET');
        await explorePage.goto();
        await stream.started;
        await expect(explorePage.listRows).toHaveCount(limits.page);
        const before = await explorePage.rowIds();
        const first = before[0];
        const arrivals: string[] = [];
        await openers(explorePage.rowFor(first)).press('Enter');
        await expect(explorePage.viewerClose).toBeFocused();
        const observer = new SseRecorder(page);
        await observer.subscribe(TOPIC);
        if (overlap !== 'full displacement') {
          arrivals.push(await owner.content.uploadImage({ isPublic: true }));
          await owner.content.setMediaVisibility([hidden], true);
          arrivals.push(hidden);
          await observer.waitForEvent(TOPIC, isAdded(arrivals[0]));
          if (overlap === 'partial overlap with removal') {
            expect(before).not.toContain(outside);
            await owner.content.setMediaVisibility([outside], false);
            await observer.waitForEvent(TOPIC, isRemoved(outside));
          }
        } else {
          for (let i = 0; i <= limits.page * 2; i++) {
            arrivals.push(await owner.content.uploadImage({ isPublic: true }));
          }
        }
        await observer.waitForEvent(TOPIC, isAdded(arrivals.at(-1)!));
        stream.release();

        const expected = await owner.content.publicIds(
          arrivals.length + before.length,
        );
        expect(expected).toEqual(
          expect.arrayContaining([...arrivals, ...before]),
        );
        expect(expected.at(-1)).toBe(before.at(-1));
        await expect
          .poll(() => explorePage.rowIds(), { timeout: timing.feed })
          .toEqual(expected);
        await expect(explorePage.viewer).toBeVisible();
        expect(explorePage.currentPost()).toBe(first);
        await explorePage.closeViewer();
        const tail = before.at(-1)!;
        const opener = openers(explorePage.rowFor(tail));
        await expect(opener).toBeEnabled();
        await opener.press('Enter');
        await expect.poll(() => explorePage.currentPost()).toBe(tail);
        if (overlap === 'partial overlap with removal') {
          const next = await owner.content.publicIds(
            expected.length + limits.page,
          );
          await expect.poll(() => explorePage.rowIds()).toEqual(next);
          expect(explorePage.currentPost()).toBe(tail);
        }
      },
    );
  }

  test(
    'recovers an upload after two failed live reads without another event',
    { tag: '@serial' },
    async ({ page, actor, explorePage }) => {
      const owner = await actor('owner');
      await connected(explorePage);
      const observer = new SseRecorder(page);
      await observer.subscribe(TOPIC);
      await page.route(
        (url) => url.pathname === items && !url.searchParams.has('cursor'),
        (route) => route.abort(),
        { times: 2 },
      );
      const added = await owner.content.uploadImage({ isPublic: true });
      await observer.waitForEvent(TOPIC, isAdded(added));

      await expect(explorePage.cardFor(added)).toBeVisible({
        timeout: timing.feed,
      });
    },
  );

  test(
    'a live snapshot restores paging after clearing a search fails',
    { tag: '@serial' },
    async ({ hold, page, actor, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      const { ordered } = await seed(owner);
      await layoutControls.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode: 'list' }),
      );
      const stream = await hold(feed, 'GET', { every: true });
      await initial(
        page,
        '/explore?search=zzznonexistentqueryzzz&searchBy=user',
      );
      await expect(explorePage.emptyState('no-results')).toBeVisible();
      const retry = page.getByRole('button', { name: 'Retry', exact: true });
      await page.route(
        (url) => url.pathname === items && !url.searchParams.has('searchTerm'),
        (route) =>
          route.fulfill({ status: 503, json: { message: 'Unavailable' } }),
        { times: 1 },
      );
      const failed = page.waitForResponse(
        (response) => new URL(response.url()).pathname === items,
      );
      await explorePage.clearSearchButton.click();
      expect((await failed).status()).toBe(503);
      await expect(retry).toBeVisible();
      stream.release();

      await expect(explorePage.listRows).toHaveCount(limits.page);
      await expect(retry).toBeHidden();
      await page
        .getByRole('button', { name: 'Load More', exact: true })
        .click();
      await expect.poll(() => explorePage.rowIds()).toEqual(ordered);
    },
  );

  test(
    'retry-only streams wait for a live connection before loading the feed',
    { tag: '@serial' },
    async ({ page, explorePage }) => {
      const requests = captureListingRequests(page);
      const connection = Promise.withResolvers<void>();
      let attempts = 0;
      await page.route(feed, async (route) => {
        attempts++;
        if (attempts <= limits.retries) {
          await route.fulfill({
            contentType: 'text/event-stream',
            body: `retry: ${timing.retry}\n\n`,
          });
          return;
        }
        await connection.promise;
        await route.continue();
      });
      try {
        await explorePage.goto();
        await expect
          .poll(() => attempts, { timeout: timing.feed })
          .toBeGreaterThan(limits.retries);
        expect(requests).toEqual([]);
      } finally {
        connection.resolve();
      }
      await expect.poll(() => requests.length).toBe(1);
    },
  );

  test(
    'editing an unloaded image keeps the loaded page and cursor, and publishing one shows it first',
    { tag: '@serial' },
    async ({ page, actor, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      await page.goto('/history');
      const published = new SseRecorder(page);
      await published.subscribe(TOPIC);
      const unpublished = await owner.content.uploadImage({ isPublic: false });
      const { older, marker, ordered, owned } = await seed(owner);
      await Promise.all(
        ordered
          .filter(owned)
          .map((id) => published.waitForEvent(TOPIC, isAdded(id))),
      );
      await page.clock.install();
      const observer = await list(explorePage, layoutControls);
      const ids = await explorePage.rowIds();
      expect(ids).not.toContain(older);
      const requests = captureListingRequests(page);
      const description = 'Updated outside the loaded page';
      await owner.content.updateImage(older, { description });
      const updated = await observer.waitForEvent(
        TOPIC,
        (event) =>
          event.event === 'resource_updated' && event.resource?.id === older,
      );
      await mark(owner, explorePage, marker);
      await page.clock.runFor(timing.settle);
      expect(await explorePage.rowIds()).toEqual(ids);
      expect(requests).toEqual([]);

      await owner.content.setMediaVisibility([unpublished], true);
      await observer.waitForEvent(TOPIC, isAdded(unpublished));
      await expect
        .poll(() => explorePage.rowIds(), { timeout: timing.feed })
        .toEqual([unpublished, ...ids]);

      const listing = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === items && url.searchParams.has('cursor');
      });
      await page.getByRole('button', { name: 'Load More' }).click();
      const { data } = await (await listing).json();
      expect(data).toContainEqual(
        expect.objectContaining({
          resource: expect.objectContaining({ id: updated.resource.id }),
        }),
      );
      await expect(explorePage.rowFor(older)).toContainText(description);
      await expect(explorePage.rowFor(unpublished)).toBeVisible();
      await contiguous(explorePage, owner, limits.page);
    },
  );

  for (const scenario of [
    'unchanged',
    'new upload',
    'saved bookmark',
  ] as const) {
    test(`an auth refresh preserves the loaded second page and its open post (${scenario})`, async ({
      page,
      actor,
      explorePage,
      layoutControls,
    }) => {
      const owner = await actor('owner');
      for (let i = 0; i <= limits.page; i++) {
        await owner.content.uploadImage({ isPublic: true });
      }
      const { displayName } = (await owner.users.getMe()).data;
      await page.clock.install();
      await layoutControls.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode: 'list' }),
      );
      await page.goto(
        `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
      );
      await expect(explorePage.listRows).toHaveCount(limits.page);
      const release = await refresh(page, items);
      await page.getByRole('button', { name: 'Load More' }).click();
      await expect(explorePage.listRows).toHaveCount(limits.page + 1);
      const ids = await explorePage.rowIds();
      const older = ids[limits.page];
      const first = explorePage.rowFor(ids[0]);
      const open = async () => {
        await openers(explorePage.rowFor(older)).press('Enter');
        await expect(explorePage.viewerClose).toBeFocused();
      };
      const saved = first.getByRole('button', { name: 'Remove bookmark' });
      if (scenario === 'saved bookmark') {
        await release(async () => {
          await first.hover();
          await first
            .getByRole('button', { name: 'Save', exact: true })
            .click();
          await expect(saved).toBeEnabled();
          await open();
        });
      } else {
        await open();
        if (scenario === 'new upload') {
          await owner.content.uploadImage({ isPublic: true });
        }
        await release();
      }
      await page.clock.runFor(timing.settle);
      await expect(explorePage.viewer).toBeVisible();
      expect(explorePage.currentPost()).toBe(older);
      expect(await explorePage.rowIds()).toEqual(ids);
      if (scenario === 'saved bookmark') {
        await explorePage.closeViewer();
        await first.hover();
        await expect(saved).toBeEnabled();
      }
    });
  }

  for (const viewer of [
    { label: 'anonymous grid', tag: '@anonymous', mode: 'grid' },
    { label: 'signed-in list', tag: '@authenticated', mode: 'list' },
  ]) {
    test(
      `renders public uploads and restores images made public again without reloading in ${viewer.label}`,
      { tag: [viewer.tag, '@serial'] },
      async ({ page, actor, explorePage, layoutControls }, testInfo) => {
        const owner = await actor('live-gallery');
        const existingId = await owner.content.uploadImage({ isPublic: true });
        await layoutControls.setSettingCookie(
          'explore',
          JSON.stringify({ viewMode: viewer.mode }),
        );
        await explorePage.open();
        await thumbnail(explorePage, existingId);
        const sse = new SseRecorder(page);
        await sse.subscribe(TOPIC);

        const imageId = await owner.content.uploadImage({ isPublic: true });
        const added = await sse.waitForEvent(TOPIC, isAdded(imageId));
        await testInfo.attach('image-added-event', {
          body: JSON.stringify(added, null, 2),
          contentType: 'application/json',
        });
        await thumbnail(explorePage, imageId);

        await owner.content.setMediaVisibility([imageId], false);
        await sse.waitForEvent(TOPIC, isRemoved(imageId));
        await expect(explorePage.mediaFor(imageId)).toHaveCount(0);

        await owner.content.setMediaVisibility([imageId], true);
        await thumbnail(explorePage, imageId);
      },
    );
  }

  test(
    'renders a live update of an image resource and ignores other resource types',
    { tag: ['@anonymous', '@serial', '@sc-1222'] },
    async ({ page, actor, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      const imageId = await owner.content.uploadImage({ isPublic: true });
      const reply = await page.request.get('/api/feeds/explore/items', {
        params: { limit: limits.page },
      });
      expect(reply.ok()).toBe(true);
      const {
        data,
      }: { data: { id: string; resource: Record<string, any> }[] } =
        await reply.json();
      const image = data.find(({ resource }) => resource.id === imageId);
      expect(image).toBeDefined();
      const resource = image!.resource;
      const name = 'Ignored collection';
      const description = 'Rendered from the live event';
      const events = [
        {
          event: 'resource_added',
          item: { ...image!, id: crypto.randomUUID(), resource: undefined },
          resource: {
            type: 'collection',
            id: crypto.randomUUID(),
            owner: resource.owner,
            isPublic: true,
            views: 0,
            createdAt: resource.createdAt,
            bookmarkCount: 0,
            collection: { name, itemCount: 1, coverUrl: resource.media.url },
          },
        },
        {
          event: 'resource_updated',
          resource: { ...resource, description },
        },
      ];
      const held = Promise.withResolvers<Route>();
      await page.route(
        (url) =>
          url.pathname === '/sse' && url.searchParams.get('topic') === TOPIC,
        (route) => held.resolve(route),
        { times: 1 },
      );
      const release = Promise.withResolvers<void>();
      await page.route(
        (url) => url.pathname === items,
        async (route) => {
          await release.promise;
          await route.continue();
        },
      );
      await layoutControls.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode: 'list' }),
      );

      try {
        await explorePage.goto();
        await expect(explorePage.rowFor(imageId)).toBeVisible();
        const rows = await explorePage.rowIds();
        const route = await held.promise;
        await route.fulfill({
          contentType: 'text/event-stream',
          body: events
            .map((event) => `data: ${JSON.stringify(event)}\n\n`)
            .join(''),
        });

        await expect(explorePage.rowFor(imageId)).toContainText(description);
        expect(await explorePage.rowIds()).toEqual(rows);
        await expect(page.getByText(name)).toHaveCount(0);
      } finally {
        release.resolve();
      }
    },
  );

  test(
    'reads only images for Explore while a collection is in the feed',
    { tag: ['@serial', '@sc-1223'] },
    async ({ page, actor, explorePage }) => {
      const owner = await actor('owner');
      const imageId = await owner.content.uploadImage({ isPublic: true });
      const name = `Published collection ${Date.now()}`;
      const collectionId = await owner.content.createCollection({ name });
      await owner.content.setMediaVisibility([collectionId], true);

      try {
        const listing = page.waitForRequest(
          (request) => new URL(request.url()).pathname === items,
          { timeout: timing.feed },
        );
        await explorePage.open();
        const { searchParams } = new URL((await listing).url());
        expect(searchParams.getAll('type[]')).toEqual(['image']);
        await expect(explorePage.cardFor(imageId)).toBeVisible();
        await expect(page.getByText(name)).toHaveCount(0);
      } finally {
        await owner.content.setMediaVisibility([collectionId], false);
      }
    },
  );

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
      expect(added.resource.id).toBe(markerId);
      expect(added.resource.type).toBe('image');

      const leaked = (await sse.events(TOPIC)).filter(
        mentions(hiddenId, deletedId),
      );
      expect(leaked).toEqual([]);
      const retired = (await sse.events(TOPIC)).filter(({ event }) =>
        event.startsWith('image_'),
      );
      expect(retired).toEqual([]);
    },
  );

  test(
    'an image that turns private on Explore stays listed in History',
    { tag: '@serial' },
    async ({ api, page, explorePage }) => {
      const imageId = await api.content.uploadImage({ isPublic: true });
      await explorePage.open();
      await expect(explorePage.mediaFor(imageId)).toBeVisible();

      await api.content.setMediaVisibility([imageId], false);
      await expect(explorePage.mediaFor(imageId)).toHaveCount(0);

      await page.getByRole('link', { name: 'History', exact: true }).click();
      await page.waitForURL('**/history');
      await expect(
        page.locator(`main img[src*="${imageId}"]`).first(),
      ).toBeVisible();
    },
  );

  test(
    'going private removes the image without publishing private changes',
    { tag: ['@anonymous', '@sc-894', '@serial'] },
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
      const removal = {
        event: 'resource_removed',
        resource: { id: imageId, type: 'image' },
      };
      expect(removed).toEqual(removal);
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
        expect(event).toEqual(removal);
      }
      await expect(explorePage.mediaFor(imageId)).toHaveCount(0);
    },
  );

  test(
    'restores a saved image with its bookmark after a failed live refresh',
    { tag: ['@authenticated', '@serial'] },
    async ({ page, actor, api, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      const { marker: live } = await seed(owner);
      await api.content.bookmarkImage(live);
      const sse = await list(explorePage, layoutControls);
      const row = explorePage.rowFor(live);
      const bookmark = row.locator('button[aria-pressed]');
      await expect(bookmark).toHaveAttribute('aria-pressed', 'true');

      await owner.content.setMediaVisibility([live], false);
      await sse.waitForEvent(TOPIC, isRemoved(live));
      await expect(row).toHaveCount(0);

      const lookups: string[] = [];
      await page.route(`/api/media/${live}/bookmark/status`, (route) => {
        lookups.push(route.request().url());
        return route.abort();
      });
      let failed = false;
      await page.route(
        (url) => url.pathname === items && !url.searchParams.has('cursor'),
        (route) => {
          failed = true;
          return route.abort();
        },
        { times: 1 },
      );
      await owner.content.setMediaVisibility([live], true);
      await sse.waitForEvent(TOPIC, isAdded(live));
      await expect(bookmark).toHaveAttribute('aria-pressed', 'true', {
        timeout: timing.feed,
      });
      expect(failed).toBe(true);
      expect(lookups).toEqual([]);
      await contiguous(explorePage, owner, limits.page);
    },
  );

  test(
    'restores an older saved image after the entire feed has loaded two images',
    { tag: '@serial' },
    async ({ api, page, actor, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      const older = await owner.content.uploadImage({ isPublic: true });
      await api.content.bookmarkImage(older);
      await owner.content.setMediaVisibility([older], false);
      const newer = [
        await owner.content.uploadImage({ isPublic: true }),
        await owner.content.uploadImage({ isPublic: true }),
      ];
      const searchTerm = (await owner.users.getMe()).data.displayName;
      const filter = { searchTerm, searchBy: 'user' };
      const publicIds = async () => {
        const reply = await page.request.get(items, {
          params: { ...filter, 'type[]': 'image' },
        });
        expect(reply.ok()).toBe(true);
        const result: { data: { resource: { id: string } }[] } =
          await reply.json();
        return result.data.map(({ resource }) => resource.id);
      };
      await page.route(
        (url) => url.pathname === items,
        (route) => {
          const url = new URL(route.request().url());
          for (const [parameter, value] of Object.entries(filter)) {
            url.searchParams.set(parameter, value);
          }
          return route.continue({ url: url.href });
        },
      );
      await layoutControls.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode: 'list', loadStrategy: 'load_more' }),
      );
      await connected(explorePage);
      const before = await publicIds();
      expect(before).toHaveLength(newer.length);
      expect(before).toEqual(expect.arrayContaining(newer));
      await expect.poll(() => explorePage.rowIds()).toEqual(before);
      const more = page.getByRole('button', { name: 'Load More', exact: true });
      await expect(more).toBeHidden();

      const observer = new SseRecorder(page);
      await observer.subscribe(TOPIC);
      await owner.content.setMediaVisibility([older], true);
      await observer.waitForEvent(TOPIC, isAdded(older));
      const expected = [older, ...before];
      expect(await publicIds()).toEqual(expected);
      await expect.poll(() => explorePage.rowIds()).toEqual(expected);
      await expect(
        explorePage.rowFor(older).locator('button[aria-pressed]'),
      ).toHaveAttribute('aria-pressed', 'true');
      await expect(more).toBeHidden();
    },
  );

  for (const { placement, offset } of [
    { placement: 'head', offset: 0 },
    { placement: 'page boundary', offset: limits.page - 1 },
  ]) {
    test(
      `keeps the loaded tail when two images from the ${placement} are published again`,
      { tag: ['@anonymous', '@serial'] },
      async ({ hold, page, actor, explorePage, layoutControls }) => {
        const owner = await actor('owner');
        const { ordered, owned } = await seed(owner);
        const pair = ordered.slice(offset, offset + 2);
        expect(pair.every(owned)).toBe(true);
        await owner.content.setMediaVisibility(pair, false);
        const stream = await hold(feed, 'GET');
        await layoutControls.setSettingCookie(
          'explore',
          JSON.stringify({ viewMode: 'list' }),
        );
        await explorePage.goto();
        await expect(explorePage.listRows).toHaveCount(limits.page);
        await stream.started;
        const sse = new SseRecorder(page);
        await sse.subscribe(TOPIC);
        await owner.content.setMediaVisibility(pair, true);
        const first = await sse.waitForEvent(TOPIC, isAdded(pair[0]));
        await sse.waitForEvent(TOPIC, isAdded(pair[1]));
        const reads = captureListingRequests(page);
        stream.release((route) =>
          route.fulfill({
            contentType: 'text/event-stream',
            body: `data: ${JSON.stringify(first)}\n\n`,
          }),
        );
        const fresh = await owner.content.publicIds(limits.page + pair.length);
        expect(fresh.slice(0, pair.length).toSorted()).toEqual(pair.toSorted());
        expect(fresh.slice(pair.length)).toEqual(
          ordered.filter((id) => !pair.includes(id)).slice(0, limits.page),
        );
        await expect
          .poll(() => explorePage.rowIds(), { timeout: timing.feed })
          .toEqual(fresh);
        if (placement === 'head') {
          expect(reads.length).toBeLessThanOrEqual(limits.reads);
        }
      },
    );
  }

  for (const phase of ['initial refresh', 'next page'] as const) {
    test(
      `coalesces removals during a pending ${phase}`,
      { tag: ['@anonymous', '@serial'] },
      async ({ hold, page, actor, explorePage, layoutControls }) => {
        const owner = await actor('owner');
        for (let i = 0; i < limits.page; i++) {
          await owner.content.uploadImage({ isPublic: true });
        }
        const { ordered, owned } = await seed(owner);
        const removed = ordered.filter(owned).slice(0, limits.burst);
        const pause = () =>
          hold((url) => url.pathname === items, 'GET', {
            fetched: true,
          });
        let listing: Gate;
        const more = page.getByRole('button', { name: 'Load More' });
        const reads = captureListingRequests(page);
        await layoutControls.setSettingCookie(
          'explore',
          JSON.stringify({ viewMode: 'list' }),
        );
        if (phase === 'initial refresh') {
          listing = await pause();
          await explorePage.goto();
        } else {
          await connected(explorePage);
          reads.length = 0;
          listing = await pause();
          await more.click();
        }
        const stream = new SseRecorder(page);
        await stream.subscribe(TOPIC);
        await expect(explorePage.listRows).toHaveCount(limits.page);
        await listing.started;
        await owner.content.setMediaVisibility(removed, false);
        for (const id of removed) {
          await stream.waitForEvent(TOPIC, isRemoved(id));
          await expect(explorePage.rowFor(id)).toHaveCount(0);
        }
        listing.release();
        await contiguous(explorePage, owner, limits.page - removed.length);
        if (phase === 'initial refresh') {
          await expect
            .poll(async () => (await explorePage.rowIds()).length, {
              timeout: timing.feed,
            })
            .toBe(limits.page);
        }
        await expect(more).toBeEnabled();
        expect(reads.length).toBeLessThan(removed.length + 1);

        const shown = (await explorePage.rowIds()).length;
        await more.click();
        await contiguous(explorePage, owner, shown + limits.page);
        for (const id of removed) {
          await expect(explorePage.rowFor(id)).toHaveCount(0);
        }
      },
    );
  }

  test(
    'keeps Load More visible and disabled while the next page loads',
    { tag: ['@anonymous', '@serial'] },
    async ({ hold, page, actor, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      for (let i = 0; i <= limits.page; i++) {
        await owner.content.uploadImage({ isPublic: true });
      }
      const next = (url: URL) =>
        url.pathname === items && url.searchParams.has('cursor');
      const listing = await hold(next, 'GET');
      await layoutControls.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode: 'list' }),
      );
      await connected(explorePage);
      await expect(explorePage.listRows).toHaveCount(limits.page);
      const more = page.getByRole('button', { name: 'Load More' });
      await expect(more).toBeEnabled();

      await more.click();
      await listing.started;
      await expect(more).toBeVisible();
      await expect(more).toBeDisabled();
      listing.release();

      await expect
        .poll(() => explorePage.listRows.count())
        .toBeGreaterThan(limits.page);
    },
  );

  test(
    'keeps live updates in the same order as a fresh load',
    { tag: ['@anonymous', '@serial'] },
    async ({ actor, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      const { marker, live, older } = await seed(owner);
      await owner.content.setMediaVisibility([live, older], false);

      const sse = await list(explorePage, layoutControls);
      const initial = await explorePage.rowIds();
      const tail = initial[limits.page - 1];

      await owner.content.setMediaVisibility([live], true);
      await expect(explorePage.rowFor(live)).toBeVisible();
      await owner.content.setMediaVisibility([older], true);
      await sse.waitForEvent(TOPIC, isAdded(older));
      await mark(owner, explorePage, marker);

      const fresh = await owner.content.publicIds(limits.page * 2);
      const end = fresh.indexOf(tail);
      expect(end).toBeGreaterThanOrEqual(limits.page);
      await expect
        .poll(() => explorePage.rowIds(), { timeout: timing.feed })
        .toEqual(fresh.slice(0, end + 1));
      await explorePage.page.getByRole('button', { name: 'Load More' }).click();
      await expect
        .poll(async () => (await explorePage.rowIds()).slice(0, fresh.length))
        .toEqual(fresh);
    },
  );

  test(
    'keeps a newly public image while the next page is loading',
    { tag: ['@anonymous', '@serial'] },
    async ({ actor, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      const { marker, older, hidden, ordered } = await seed(owner);
      const sse = await list(explorePage, layoutControls);
      await owner.content.setMediaVisibility([older], false);
      await sse.waitForEvent(TOPIC, isRemoved(older));

      await whilePaging(explorePage, async () => {
        await owner.content.setMediaVisibility([older], true);
        await sse.waitForEvent(TOPIC, isAdded(older));
        await owner.content.setMediaVisibility([hidden], false);
        await sse.waitForEvent(TOPIC, isRemoved(hidden));
        await mark(owner, explorePage, marker);
      });
      const expected = [
        older,
        ...ordered.filter((id) => id !== hidden && id !== older),
      ];
      await expect
        .poll(
          async () => (await explorePage.rowIds()).slice(0, expected.length),
          {
            timeout: timing.feed,
          },
        )
        .toEqual(expected);
      await expect(explorePage.rowFor(hidden)).toHaveCount(0);
    },
  );

  test(
    'keeps live additions when a removal lands during a pending page',
    { tag: ['@anonymous', '@serial'] },
    async ({ actor, explorePage, layoutControls }) => {
      const owner = await actor('owner');
      const { marker, live, visible } = await seed(owner);
      await owner.content.setMediaVisibility([live], false);
      const sse = await list(explorePage, layoutControls);
      await whilePaging(explorePage, async () => {
        await owner.content.setMediaVisibility([live], true);
        await sse.waitForEvent(TOPIC, isAdded(live));
        await mark(owner, explorePage, marker);
        await owner.content.setMediaVisibility([visible], false);
        await sse.waitForEvent(TOPIC, isRemoved(visible));
        await expect(explorePage.rowFor(visible)).toHaveCount(0);
      });
      await contiguous(explorePage, owner, limits.page * 2);
      await expect(explorePage.rowFor(live)).toBeVisible();
      await expect(explorePage.rowFor(visible)).toHaveCount(0);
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

        for (const topic of ['*', 'unknown', 'public-feed']) {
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
      async ({ page, signIn, actor, settingsApi, explorePage }) => {
        await settingsApi.set('access', { allowUnauthenticatedAccess: false });
        const owner = await actor('owner');

        await explorePage.goto();
        const anonymous = new SseRecorder(page);
        expect(await anonymous.status(TOPIC)).toBeGreaterThanOrEqual(400);

        const account = unique('viewer');
        await provisionUser(account);
        const viewerPage = await signIn(account);
        await new ExplorePage(viewerPage).open();
        const viewer = new SseRecorder(viewerPage);
        await viewer.subscribe(TOPIC);

        const imageId = await owner.content.uploadImage({ isPublic: true });
        await viewer.waitForEvent(TOPIC, isAdded(imageId));
      },
    );
  },
);
