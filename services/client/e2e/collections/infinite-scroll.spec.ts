import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { ApiClient } from '@e2e/helpers/api';
import { captureListingRequests } from '@e2e/helpers/listingRequests';
import { resolveBaseURL } from '@e2e/helpers/session';
import { initial, live, thumbnail } from '@e2e/helpers/ssr';
import { MediaFeedPage, openers } from '@e2e/pages/MediaFeedPage';
import type { Page, Route } from '@playwright/test';

const limits = { page: 2, images: 5, size: 24 } as const;
const timing = { settle: 1000, next: 10000 } as const;

async function seed(api: ApiClient, label: string, count: number) {
  const name = `${label} ${Date.now()}`;
  const id = await api.content.createCollection({ name });
  const images = [];
  for (let index = 0; index < count; index++) {
    const image = await api.content.uploadImage({ isPublic: false });
    await api.content.addImageToCollection(id, image);
    images.push(image);
  }
  return { id, name, images };
}

async function hold(page: Page, id: string) {
  const held = Promise.withResolvers<Route>();
  const path = `/api/feeds/${id}/items`;
  await page.route(
    (url) => url.pathname === path && url.searchParams.has('cursor'),
    held.resolve,
    { times: 1 },
  );
  await page.clock.install();
  await initial(page, `/collection/${id}`, path);
  const cards = openers(page);
  await expect(cards).toHaveCount(limits.page);
  await page.getByRole('button', { name: 'Load More', exact: true }).click();
  const route = await held.promise;
  const response = await route.fetch();
  expect(response.ok()).toBe(true);

  async function release() {
    const late = page.waitForResponse(
      (reply) => reply.request() === route.request(),
    );
    await route.fulfill({ response });
    await (await late).finished();
    await page.clock.runFor(timing.settle);
  }
  return { cards, release };
}

async function remove(page: Page) {
  const card = page.locator('main [data-slot="media-card"]').first();
  await card.hover();
  await card.getByRole('button', { name: 'Collection item actions' }).click();
  await page.getByRole('menuitem', { name: 'Remove from Collection' }).click();
  await page.getByRole('button', { name: 'Remove', exact: true }).click();
}

type Node = { type: string; data?: unknown[] } | null;

async function strip(route: Route) {
  const response = await route.fetch();
  const body: { nodes: Node[] } = await response.json();
  for (const node of body.nodes) {
    const root = node?.data?.[0];
    if (!node?.data || typeof root !== 'object' || root === null) continue;
    if (!('collection' in root)) continue;
    node.data.push(null);
    Object.assign(root, { collection: node.data.length - 1 });
  }
  await route.fulfill({ response, json: body });
}

async function orphan(page: Page, id: string) {
  const path = `/collection/${id}`;
  await page.goto('/collections');
  await expect(page.locator('html')).toHaveAttribute('data-ready', '');
  await page.route((url) => url.pathname === `${path}/__data.json`, strip);
  const details = (url: URL) => url.pathname === `/api/collections/${id}`;
  const fail = (route: Route) =>
    route.fulfill({ status: 500, json: { message: 'Unavailable' } });
  await page.route(details, fail);
  return {
    open: async () => {
      await page.locator(`a[href="${path}"]:visible`).first().click();
      await page.waitForURL((url) => url.pathname === path);
    },
    restore: () => page.unroute(details, fail),
  };
}

test.describe('Collection paginated loading', () => {
  test('concurrent collection edits preserve both fields', async ({
    api,
    page,
  }) => {
    const { id, name } = await seed(api, 'Concurrent', 1);
    const renamed = `${name} renamed`;
    const description = `Description ${Date.now()}`;
    const pending = Promise.withResolvers<Route>();
    let held = false;
    await page.route(
      (url) => url.pathname === `/api/collections/${id}`,
      (route) => {
        if (route.request().method() !== 'PATCH' || held)
          return route.fallback();
        held = true;
        pending.resolve(route);
      },
    );
    await page.goto(`/collection/${id}`);
    await page.getByRole('button', { name, exact: true }).click();
    const title = page.getByPlaceholder('Collection name...', { exact: true });
    await title.fill(renamed);
    await title.press('Enter');
    const route = await pending.promise;
    const response = await route.fetch();
    expect(response.ok()).toBe(true);
    await page
      .getByRole('button', { name: 'Click to add a description...' })
      .click();
    const input = page.getByPlaceholder('Add a description...', {
      exact: true,
    });
    await input.fill(description);
    await input.press('Control+Enter');
    await route.fulfill({ response });
    await expect(
      page.getByRole('button', { name: renamed, exact: true }),
    ).toBeVisible();
    await expect(
      page.getByRole('button', { name: description, exact: true }),
    ).toBeVisible();
    await page.locator('main a[href="/collections"]').click();
    await expect(
      page.getByRole('heading', { name: renamed, exact: true }),
    ).toBeVisible();
    await page.getByRole('heading', { name: renamed, exact: true }).click();
    await expect(
      page.getByRole('button', { name: description, exact: true }),
    ).toBeVisible();
  });

  test.beforeEach(async ({ page }) => {
    await page.context().addCookies([
      {
        name: 'settings.collections',
        value: JSON.stringify({
          viewMode: 'grid',
          pageSize: limits.page,
          loadStrategy: 'load_more',
        }),
        url: resolveBaseURL(),
      },
    ]);
  });

  test('collection navigation isolates pending items and share controls', async ({
    api,
    page,
    collectionsPage,
  }) => {
    const first = await seed(api, 'First', limits.page + 1);
    const second = await seed(api, 'Second', 1);
    await api.shares.publishCollectionShare(first.id);
    const { cards, release } = await hold(page, first.id);
    const manage = page.getByTitle('Manage share link');
    const share = page.getByTitle('Share this collection');
    await expect(manage).toBeVisible();
    const origin = await page.evaluate(() => performance.timeOrigin);
    await page.locator('main a[href="/collections"]').click();
    await expect(collectionsPage.heading).toBeVisible();
    await page.getByRole('heading', { name: second.name, exact: true }).click();
    await expect(page.getByRole('button', { name: second.name })).toBeVisible();
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
    const current = page.locator(`main img[src*="${second.images[0]}"]`);
    await expect.soft(current).toBeVisible();

    await release();
    await expect(cards).toHaveCount(1);
    await expect(current).toBeVisible();
    await expect(share).toBeVisible();

    await page.evaluate(() => history.go(-2));
    await expect(page.getByRole('button', { name: first.name })).toBeVisible();
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
    await expect(manage).toBeVisible();

    await page.evaluate(() => history.go(2));
    await expect(page.getByRole('button', { name: second.name })).toBeVisible();
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
    await expect(share).toBeVisible();
  });

  for (const exit of ['Escape', 'Back'] as const) {
    test(`keeps the viewer closed after ${exit} while collection metadata was pending`, async ({
      api,
      page,
      historyPage,
    }) => {
      const {
        id,
        images: [image],
      } = await seed(api, 'Viewer exit', 1);
      await page.clock.install();
      await historyPage.useGridView();
      await historyPage.goto();
      const historyCard = historyPage.cardFor(image);
      await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
      const origin = await page.evaluate(() => performance.timeOrigin);
      const path = `/collection/${id}`;
      await historyPage.collectionBadgeIn(historyCard, id).click();
      await expect(page).toHaveURL(path);
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
      const media = new MediaFeedPage(page);
      const trigger = openers(media.cardFor(image));
      await expect(trigger).toBeEnabled();

      const pending = Promise.withResolvers<Route>();
      await page.route(
        (url) =>
          url.pathname === `${path}/__data.json` ||
          url.pathname === `/api/collections/${id}`,
        pending.resolve,
        { times: 1 },
      );
      await trigger.press('Enter');
      await expect(media.viewerClose).toBeFocused();
      const route = await pending.promise;
      const response = await route.fetch();
      expect(response.ok()).toBe(true);

      if (exit === 'Escape') {
        await page.keyboard.press('Escape');
        await expect(trigger).toBeFocused();
      } else {
        await page.goBack();
        await expect(historyCard).toBeVisible();
      }

      const destination = exit === 'Escape' ? path : '/history';
      await expect(page).toHaveURL(destination);
      await expect(media.viewer).toBeHidden();
      const finished = page.waitForResponse(
        (reply) => reply.request() === route.request(),
      );
      await route.fulfill({ response });
      await (await finished).finished();
      await page.clock.runFor(timing.settle);
      await expect(page).toHaveURL(destination);
      await expect(media.viewer).toHaveCount(0);
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
      if (exit === 'Escape') {
        await expect(trigger).toBeFocused();
      } else {
        await expect(historyCard).toBeVisible();
      }
    });
  }

  test('a refresh after deletion hides items even when a pending page arrives', async ({
    api,
    page,
  }) => {
    const { id, name } = await seed(api, 'Removed', limits.page + 1);
    await page.route(`**/api/collections/${id}`, async (route) => {
      if (route.request().method() !== 'PATCH') return route.fallback();
      const response = await route.fetch();
      expect(response.ok()).toBe(true);
      await api.content.deleteCollection(id, { deleteImages: false });
      await route.fulfill({
        response,
        headers: { ...response.headers(), 'x-auth-refreshed': '1' },
      });
    });
    const { cards, release } = await hold(page, id);
    const origin = await page.evaluate(() => performance.timeOrigin);
    await page.getByRole('button', { name }).click();
    const input = page.getByPlaceholder('Collection name...', { exact: true });
    await input.fill(`${name} renamed`);
    await input.press('Enter');

    const unavailable = page.getByRole('heading', {
      name: 'Share unavailable',
    });
    await expect(unavailable).toBeVisible();
    await expect(cards).toHaveCount(0);
    await release();
    await expect(unavailable).toBeVisible();
    await expect(cards).toHaveCount(0);
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
  });

  for (const change of ['page size', 'removal'] as const) {
    test(`a failed reload after ${change} keeps the collection and can retry`, async ({
      api,
      page,
    }) => {
      const { id, name, images } = await seed(api, 'Reload', limits.images);
      await page.goto(`/collection/${id}`);
      const cards = openers(page);
      await expect(cards).toHaveCount(limits.page);
      const total = (n: number) =>
        page.getByText(`${n} items`, { exact: true });
      await expect(total(images.length)).toBeVisible();
      const path = `/api/feeds/${id}/items`;
      const pending = Promise.withResolvers<Route>();
      let held = false;
      await page.route(
        (url) => url.pathname === path,
        (route) => {
          if (route.request().method() !== 'GET' || held)
            return route.fallback();
          held = true;
          pending.resolve(route);
        },
      );
      let expected = images.length;
      if (change === 'page size') {
        await page.getByLabel('View preferences', { exact: true }).click();
        await page
          .getByRole('radio', { name: new RegExp(`\\b${limits.size}$`) })
          .click();
        await page.keyboard.press('Escape');
        await expect(page.getByRole('dialog')).toBeHidden();
      } else {
        await remove(page);
        expected--;
      }
      const request = await pending.promise;
      await expect.soft(total(0)).toBeHidden();
      await request.fulfill({ status: 503, json: { message: 'Unavailable' } });
      const retry = page.getByRole('button', { name: 'Retry', exact: true });
      const missing = page.getByText('Collection not found', { exact: true });
      await expect(retry.or(missing)).toBeVisible();
      await expect(page.getByRole('button', { name })).toBeVisible();
      await expect.soft(total(0)).toBeHidden();
      await expect(missing).toBeHidden();
      await retry.click();
      await expect(total(expected)).toBeVisible();
      await expect(cards).toHaveCount(
        change === 'page size' ? expected : limits.page,
      );
    });
  }

  for (const loadStrategy of ['load_more', 'infinite_scroll'] as const) {
    test(`a failed append keeps the images until the same cursor is retried in ${loadStrategy}`, async ({
      api,
      page,
      layoutControls,
    }) => {
      const { id, images } = await seed(api, 'Retry', limits.page + 1);
      await layoutControls.setSettingCookie(
        'collections',
        JSON.stringify({
          viewMode: 'grid',
          pageSize: limits.page,
          loadStrategy,
        }),
      );
      await page.setViewportSize({ width: 1280, height: 1200 });
      await page.clock.install();
      const path = `/api/feeds/${id}/items`;
      const requests = captureListingRequests(page, path);
      await page.route(
        (url) => url.pathname === path && url.searchParams.has('cursor'),
        (route) =>
          route.fulfill({ status: 503, json: { message: 'Unavailable' } }),
        { times: 1 },
      );
      await page.goto(`/collection/${id}`);
      if (loadStrategy === 'load_more') {
        await page
          .getByRole('button', { name: 'Load More', exact: true })
          .click();
      }
      const retry = page.getByRole('button', { name: 'Retry', exact: true });
      await expect(retry).toBeVisible();
      const cards = openers(page);
      await expect(cards).toHaveCount(limits.page);
      const [first] = requests;
      expect(new URL(first).searchParams.get('cursor')).toBeTruthy();

      const media = new MediaFeedPage(page);
      await cards.first().press('Enter');
      await expect(media.viewerClose).toBeFocused();
      await media.closeViewer();
      await page.clock.runFor(timing.settle);
      await expect(retry).toBeVisible();
      expect(requests).toEqual([first]);

      await retry.click();
      await expect(cards).toHaveCount(images.length);
      await expect(retry).toBeHidden();
      expect(requests).toEqual([first, first]);
      for (const image of images) {
        await expect(page.locator(`main img[src*="${image}"]`)).toHaveCount(1);
      }
    });
  }

  for (const [status, origin] of [
    [403, 'Load More'],
    [404, 'Load More'],
    [410, 'Load More'],
    [403, 'viewer prefetch'],
  ] as const) {
    test(`losing collection access on ${origin} (${status}) hides the listing without retry`, async ({
      api,
      page,
    }) => {
      const { id } = await seed(api, 'Unavailable', limits.page + 1);
      await page.goto(`/collection/${id}`);
      const cards = openers(page);
      await expect(cards).toHaveCount(limits.page);
      const pending = Promise.withResolvers<Route>();
      const media = new MediaFeedPage(page);
      await page.route(
        (url) =>
          url.pathname === `/api/feeds/${id}/items` &&
          url.searchParams.has('cursor'),
        pending.resolve,
        { times: 1 },
      );

      const more = page.getByRole('button', { name: 'Load More', exact: true });
      if (origin === 'viewer prefetch') {
        await live(page, cards.first());
        await cards.first().press('Enter');
        await expect(media.viewerClose).toBeFocused();
      } else {
        await more.click();
      }
      const request = await pending.promise;
      await request.fulfill({
        status,
        json: { error: { message: 'Unavailable' } },
      });
      await expect(media.viewer).toBeHidden();
      await expect.poll(() => media.currentPost()).toBeNull();
      await expect(
        page.getByText('Collection not found', { exact: true }),
      ).toBeVisible();
      await expect(page.getByRole('button', { name: 'Retry' })).toBeHidden();
      await expect(cards).toHaveCount(0);
      await expect(more).toBeHidden();
    });
  }

  test('a failed details read shows a retryable failure that restores the header', async ({
    api,
    page,
  }) => {
    const { id, name } = await seed(api, 'Details', 1);
    const { open, restore } = await orphan(page, id);
    await open();

    const retry = page.getByRole('button', { name: 'Retry', exact: true });
    await expect(
      page.getByText('Could not load collection', { exact: true }),
    ).toBeVisible();
    await expect(retry).toBeVisible();
    await expect(openers(page)).toHaveCount(0);

    await restore();
    await retry.click();
    await expect(page.getByRole('button', { name })).toBeVisible();
    await expect(
      page.getByRole('link', { name: 'Add images', exact: true }),
    ).toBeVisible();
    await expect(openers(page)).toHaveCount(1);
    await expect(retry).toBeHidden();
  });

  test('losing items access is not masked by a failed details read', async ({
    api,
    page,
  }) => {
    const { id } = await seed(api, 'Masked', 1);
    const { open } = await orphan(page, id);
    await page.route(
      (url) => url.pathname === `/api/feeds/${id}/items`,
      (route) =>
        route.fulfill({
          status: 404,
          json: { error: { message: 'Unavailable' } },
        }),
    );
    await open();

    await expect(
      page.getByText('Collection not found', { exact: true }),
    ).toBeVisible();
    await expect(page.getByRole('button', { name: 'Retry' })).toBeHidden();
  });

  test('retries a failed prefetch from the last open post', async ({
    api,
    page,
  }) => {
    const { id, images } = await seed(api, 'Viewer', limits.page + 1);
    const path = `/api/feeds/${id}/items`;
    const requests = captureListingRequests(page, path);
    await page.route(
      (url) => url.pathname === path && url.searchParams.has('cursor'),
      (route) => route.fulfill({ status: 503, json: {} }),
      { times: 1 },
    );
    const main = await initial(page, `/collection/${id}`, path);
    const next = images.find((image) => !thumbnail(image).test(main));
    if (!next) throw new Error('Expected another page');
    const media = new MediaFeedPage(page);
    await openers(page).last().click();
    const retry = media.viewer.getByRole('button', { name: 'Retry' });
    await expect(retry).toBeVisible();
    await expect.poll(() => media.currentPost()).not.toBeNull();
    const last = media.currentPost();
    const [failed] = requests;
    await retry.click();
    await expect(media.viewerNext).toBeEnabled();
    expect(media.currentPost()).toBe(last);
    expect(requests).toEqual([failed, failed]);
    await media.viewerNext.click();
    await expect.poll(() => media.currentPost()).toBe(next);
    await expect(media.viewer).toBeVisible();
  });

  test('continues loading while the end of the grid stays visible', async ({
    api,
    page,
    layoutControls,
  }) => {
    const { id, images } = await seed(api, 'Tall', limits.images);
    await layoutControls.setSettingCookie(
      'collections',
      JSON.stringify({
        viewMode: 'grid',
        pageSize: limits.page,
        loadStrategy: 'infinite_scroll',
      }),
    );
    await page.setViewportSize({ width: 1440, height: 2600 });
    await page.goto(`/collection/${id}`);
    await expect(openers(page)).toHaveCount(images.length);
    for (const image of images) {
      await expect(page.locator(`main img[src*="${image}"]`)).toHaveCount(1);
    }
  });

  test(
    'lists the newest added first and follows the next link of the last page',
    { tag: '@sc-1223' },
    async ({ api, page }) => {
      const id = await api.content.createCollection({
        name: `Ordered ${Date.now()}`,
      });
      const uploaded: string[] = [];
      for (let index = 0; index < limits.images; index++) {
        uploaded.push(await api.content.uploadImage({ isPublic: false }));
      }
      const added = [2, 0, 4, 1, 3].map((index) => uploaded[index]);
      for (const image of added) {
        await api.content.addImageToCollection(id, image);
      }
      const newest = added.toReversed();
      const shows = async (count: number) => {
        await expect(openers(page)).toHaveCount(count);
        for (const image of newest.slice(0, count)) {
          await expect(page.locator(`main img[src*="${image}"]`)).toHaveCount(
            1,
          );
        }
      };
      const path = `/api/feeds/${id}/items`;
      await page.route(
        (url) => url.pathname === path && url.searchParams.has('cursor'),
        async (route) => {
          const response = await route.fetch();
          const body: { meta: { next: string } } = await response.json();
          body.meta.next = `${body.meta.next}&trace=followed`;
          await route.fulfill({ response, json: body });
        },
        { times: 1 },
      );

      await page.goto(`/collection/${id}`);
      await shows(limits.page);
      const more = page.getByRole('button', { name: 'Load More', exact: true });
      await more.click();
      await shows(limits.page * 2);

      const following = page.waitForRequest(
        (request) => new URL(request.url()).pathname === path,
        { timeout: timing.next },
      );
      await more.click();
      const { searchParams } = new URL((await following).url());
      expect(searchParams.get('trace')).toBe('followed');
      await shows(limits.images);
    },
  );

  test('appends more items via the Load More button', async ({ api, page }) => {
    const { id: collectionId, images } = await seed(
      api,
      'Paginated',
      limits.images,
    );

    const main = await initial(
      page,
      `/collection/${collectionId}`,
      `/api/feeds/${collectionId}/items`,
    );
    const total = `${images.length} items`;
    expect(main).toContain(total);
    await expect(page.getByText(total, { exact: true })).toBeVisible();
    expect(images.filter((id) => thumbnail(id).test(main))).toHaveLength(
      limits.page,
    );

    const cards = openers(page);
    await expect(cards.first()).toBeVisible();
    await expect(cards).toHaveCount(limits.page);

    const loadMore = page.getByRole('button', {
      name: 'Load More',
      exact: true,
    });
    await expect(loadMore).toBeVisible();

    await loadMore.click();
    await expect(cards).toHaveCount(limits.page * 2);
    await expect(page.getByText(total, { exact: true })).toBeVisible();

    await loadMore.click();
    await expect(cards).toHaveCount(limits.images);
    await expect(loadMore).toBeHidden();
  });

  test('removing an item after every page loaded lowers the item count', async ({
    api,
    page,
  }) => {
    const { id, images } = await seed(api, 'Count', limits.images);
    await page.goto(`/collection/${id}`);
    const cards = openers(page);
    const total = (n: number) => page.getByText(`${n} items`, { exact: true });
    const more = page.getByRole('button', { name: 'Load More', exact: true });
    await expect(cards).toHaveCount(limits.page);
    await expect(total(images.length)).toBeVisible();

    await more.click();
    await expect(cards).toHaveCount(limits.page * 2);
    await more.click();
    await expect(cards).toHaveCount(images.length);
    await expect(more).toBeHidden();

    await remove(page);
    await expect(cards).toHaveCount(images.length - 1);
    await expect(total(images.length - 1)).toBeVisible();
  });
});
