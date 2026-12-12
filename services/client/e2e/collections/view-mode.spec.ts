import type { Route } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { FILLER_PATTERN, seedCollectionsAhead } from '../helpers/collections';
import { captureListingRequests } from '../helpers/listingRequests';
import { beforeMount, initial } from '../helpers/ssr';

const limits = { page: 2 } as const;
const timing = { settle: 1000, search: 300, delay: 100 } as const;

test.describe('Collections view mode', () => {
  test('applies a search typed before hydration', async ({
    api,
    page,
    collectionsPage,
  }) => {
    const name = `Existing ${Date.now()}`;
    const term = `Absent ${Date.now()}`;
    await api.content.createCollection({ name });
    await beforeMount(page, '/collections', () =>
      collectionsPage.searchInput.fill(term),
    );
    await expect(collectionsPage.searchInput).toHaveValue(term);
    await expect(
      page.getByRole('heading', { name: 'No collections found' }),
    ).toBeVisible();
    await expect(page.getByText(name, { exact: true })).toHaveCount(0);
  });

  for (const action of ['search', 'mode change'] as const) {
    test(`a fast ${action} skips the skeleton`, async ({
      api,
      page,
      collectionsPage,
      layoutControls,
    }) => {
      const name = `Quick ${Date.now()}`;
      const id = await api.content.createCollection({ name });
      const viewMode = action === 'search' ? 'grid' : 'table';
      await layoutControls.setSettingCookie(
        'collections',
        JSON.stringify({ viewMode }),
      );
      await page.clock.install();
      await initial(page, '/collections');
      await page.clock.pauseAt(new Date(Date.now() + timing.settle));
      const skeleton = page.locator('main .animate-pulse.rounded-none').first();
      const pending = Promise.withResolvers<void>();
      const release = Promise.withResolvers<void>();
      await page.route(
        (url) => url.pathname === '/api/collections',
        async (route) => {
          pending.resolve();
          await release.promise;
          await route.continue();
        },
      );
      if (action === 'search') {
        await collectionsPage.searchInput.fill(name);
        await page.clock.runFor(timing.search - 1);
        expect.soft(await skeleton.isVisible()).toBe(false);
        expect.soft(await collectionsPage.cardFor(id).isVisible()).toBe(true);
        await page.clock.runFor(1);
      } else {
        await collectionsPage.setViewMode('grid');
      }
      await pending.promise;
      await page.clock.runFor(timing.delay - 1);
      expect.soft(await skeleton.isVisible()).toBe(false);
      expect.soft(await collectionsPage.cardFor(id).isVisible()).toBe(true);
      release.resolve();
      await expect(collectionsPage.cardFor(id)).toBeVisible();
      await expect(skeleton).toBeHidden();
    });
  }

  test('keeps the skeleton visible when a pending search is replaced without loaded rows', async ({
    page,
    collectionsPage,
    layoutControls,
    api,
  }) => {
    const name = `Pending ${Date.now()}`;
    await api.content.createCollection({ name });
    await layoutControls.setSettingCookie(
      'collections',
      JSON.stringify({ viewMode: 'grid' }),
    );
    await page.clock.install();
    await initial(page, '/collections');
    await collectionsPage.searchInput.fill(`Absent ${Date.now()}`);
    await expect(
      page.getByRole('heading', { name: 'No collections found' }),
    ).toBeVisible();
    const release = Promise.withResolvers<void>();
    await page.route(
      (url) => url.pathname === '/api/collections',
      async (route) => {
        await release.promise;
        await route.continue();
      },
    );
    const pending = page.waitForRequest(
      (request) => new URL(request.url()).pathname === '/api/collections',
    );
    await collectionsPage.searchInput.fill('Pending');
    await pending;
    const skeleton = page.locator('main .animate-pulse.rounded-none').first();
    await expect(skeleton).toBeVisible();
    await page.clock.pauseAt(new Date(Date.now() + timing.settle));
    const filtered = page.waitForRequest((request) => {
      const url = new URL(request.url());
      return (
        url.pathname === '/api/collections' &&
        url.searchParams.get('searchTerm') === name
      );
    });
    await collectionsPage.searchInput.fill(name);
    await page.clock.runFor(timing.search);
    await filtered;
    expect.soft(await skeleton.isVisible()).toBe(true);

    release.resolve();
    await page.clock.resume();
    await expect(
      page.getByRole('heading', { name, level: 3, exact: true }),
    ).toBeVisible();
  });

  test('retrying a failed search after paging starts the new query without a cursor', async ({
    page,
    collectionsPage,
    layoutControls,
    api,
  }) => {
    const term = `Target ${Date.now()}`;
    const { targetId } = await seedCollectionsAhead(
      api,
      term,
      limits.page * 2 + 1,
    );
    await layoutControls.setSettingCookie(
      'collections',
      JSON.stringify({ viewMode: 'grid' }),
    );
    await layoutControls.setSettingCookie(
      'table',
      JSON.stringify({ collections: { pageSize: limits.page } }),
    );
    const path = '/api/collections';
    await initial(page, '/collections', path);
    const more = page.getByRole('button', { name: 'Load More', exact: true });
    const rows = page.getByRole('heading', { name: FILLER_PATTERN, level: 3 });
    await expect(rows).toHaveCount(limits.page);
    await more.click();
    await expect(rows).toHaveCount(limits.page * 2);
    await expect(more).toBeEnabled();

    const requests = captureListingRequests(page, path);
    await page.route(
      (url) =>
        url.pathname === path && url.searchParams.get('searchTerm') === term,
      (route) =>
        route.fulfill({ status: 503, json: { message: 'Unavailable' } }),
      { times: 1 },
    );
    await collectionsPage.searchInput.fill(term);
    const retry = page.getByRole('button', { name: 'Retry', exact: true });
    await expect(retry).toBeVisible();
    await expect(
      page.getByRole('button', { name: 'Load More', disabled: false }),
    ).toBeHidden();
    await retry.click();
    await expect(collectionsPage.cardFor(targetId)).toBeVisible();
    await expect(rows).toHaveCount(0);
    await expect(retry).toBeHidden();
    await expect(more).toBeHidden();
    expect(requests).toHaveLength(2);
    for (const request of requests) {
      const { searchParams } = new URL(request);
      expect(searchParams.get('searchTerm')).toBe(term);
      expect(searchParams.has('cursor')).toBe(false);
    }
  });

  for (const failed of [false, true]) {
    const title = failed
      ? 'a late table error cannot hide a newer empty search'
      : 'a late table reload cannot replace a newer search';

    test(title, async ({ page, collectionsPage, layoutControls, api }) => {
      const name = `Matching ${Date.now()}`;
      const term = failed ? `Absent ${Date.now()}` : name;
      const match = await api.content.createCollection({ name });
      const other = await api.content.createCollection({
        name: `Other ${Date.now()}`,
      });
      await layoutControls.setSettingCookie(
        'collections',
        JSON.stringify({ viewMode: 'grid' }),
      );
      await page.clock.install();
      await initial(page, '/collections');
      await expect(
        page.getByRole('heading', { name, level: 3, exact: true }),
      ).toBeVisible();

      const held = Promise.withResolvers<Route>();
      await page.route(
        (url) =>
          url.pathname === '/api/collections' &&
          !url.searchParams.has('searchTerm'),
        held.resolve,
        { times: 1 },
      );
      await collectionsPage.setViewMode('table');
      const route = await held.promise;
      const response = await route.fetch();
      expect(response.ok()).toBe(true);
      const filtered = page.waitForResponse((reply) => {
        const url = new URL(reply.url());
        return (
          url.pathname === '/api/collections' &&
          url.searchParams.get('searchTerm') === term
        );
      });
      await collectionsPage.searchInput.fill(term);
      const result = await filtered;
      expect(result.ok()).toBe(true);
      await result.finished();
      const current = failed
        ? page.getByRole('heading', { name: 'No collections found' })
        : collectionsPage.rowFor(match);
      await expect(current).toBeVisible();
      await expect(collectionsPage.rowFor(other)).toHaveCount(0);

      const reload = page.waitForResponse(
        (reply) => reply.request() === route.request(),
      );
      if (failed) {
        await route.fulfill({ status: 500, json: { message: 'Load failed' } });
      } else {
        await route.fulfill({ response });
      }
      await (await reload).finished();
      await page.clock.runFor(timing.settle);
      await expect(current).toBeVisible();
      await expect(collectionsPage.rowFor(other)).toHaveCount(0);
      await expect(page.getByRole('button', { name: 'Retry' })).toBeHidden();
    });
  }

  test('switches to table mode and persists the choice across reload', async ({
    page,
    collectionsPage,
    layoutControls,
    api,
  }) => {
    await api.content.createCollection({ name: `E2E ViewMode ${Date.now()}` });

    await collectionsPage.goto();
    await expect(collectionsPage.heading).toBeVisible();

    await collectionsPage.setViewMode('table');

    await expect(page.getByRole('table')).toBeVisible();
    await expect
      .poll(async () => {
        const cookie = await layoutControls.readSettingCookie('collections');
        return cookie ? JSON.parse(cookie).viewMode : null;
      })
      .toBe('table');

    await page.reload();
    await expect(collectionsPage.heading).toBeVisible();

    await expect(page.getByRole('table')).toBeVisible();
    const persisted = await layoutControls.readSettingCookie('collections');
    expect(persisted).not.toBeNull();
    expect(JSON.parse(persisted as string).viewMode).toBe('table');
  });
});
