import { expect, test } from '@e2e/fixtures/auth.fixture';
import { captureFeedLoads } from '@e2e/helpers/listingRequests';
import { beforeMount, initial, thumbnail } from '@e2e/helpers/ssr';
import { ExplorePage } from '@e2e/pages/ExplorePage';
import type { Page } from '@playwright/test';

const HOLD_WINDOW_MS = 5000;
const timing = { navigation: 600 } as const;

test('a queued Explore search cannot rewrite History after navigation', async ({
  page,
  explorePage,
}) => {
  await explorePage.gotoWithPausedClock(() => explorePage.goto());
  const polluted: string[] = [];
  page.on('request', (request) => {
    const url = new URL(request.url());
    if (
      url.pathname === '/history/__data.json' &&
      url.searchParams.has('search')
    ) {
      polluted.push(request.url());
    }
  });
  await explorePage.searchInput.fill('queued Explore search');
  await page.getByRole('link', { name: 'History', exact: true }).click();
  await page.clock.runFor(timing.navigation);
  await expect(
    page.getByRole('heading', { name: 'Upload History', exact: true }),
  ).toBeVisible();
  await page.clock.runFor(HOLD_WINDOW_MS);
  await expect(page).toHaveURL(/\/history$/);
  expect(polluted).toEqual([]);
});

async function unfiltered(explore: ExplorePage, url: string, image: string) {
  const { page } = explore;
  const listings = captureFeedLoads(page);
  const release = Promise.withResolvers<void>();
  const stream = (url: URL) =>
    url.pathname === '/sse' && url.searchParams.get('topic') === 'public-feed';
  const opened = page.waitForResponse((reply) => stream(new URL(reply.url())));
  await page.route(
    stream,
    async (route) => {
      await release.promise;
      await route.continue();
    },
    { times: 1 },
  );

  try {
    const connecting = page.waitForRequest((request) =>
      stream(new URL(request.url())),
    );
    const main = await initial(page, url);
    await connecting;
    expect(main).toMatch(thumbnail(image));
    await expect(explore.mediaFor(image)).toBeVisible();
    expect(listings).toEqual([]);
  } finally {
    release.resolve();
  }
  expect((await opened).status()).toBe(200);
  await expect.poll(() => listings.length).toBe(1);
  expect(new URL(listings[0]).searchParams.has('searchTerm')).toBe(false);
  return listings;
}

async function arrival(page: Page, explorePage: ExplorePage) {
  const term = 'zzznonexistentqueryzzz';
  const listings = captureFeedLoads(page);
  const main = await initial(page, `/explore?search=${term}&searchBy=user`);
  expect(main).toContain('No images found');
  await expect(explorePage.searchInput).toHaveValue(term);
  await expect(explorePage.emptyState('no-results')).toBeVisible();
  expect(listings).toEqual([]);
  return listings;
}

async function expectClearHolds(
  page: Page,
  explorePage: ExplorePage,
  listings: string[],
) {
  await page.clock.runFor(HOLD_WINDOW_MS);

  await expect(explorePage.feedItems.first()).toBeVisible();
  await expect(explorePage.searchInput).toHaveValue('');
  await expect(explorePage.emptyState('no-results')).toHaveCount(0);
  expect(
    listings.filter((url) => url.includes('searchTerm=')),
    `late refiltering requests: ${JSON.stringify(listings)}`,
  ).toHaveLength(0);
  expect(listings, JSON.stringify(listings)).toHaveLength(1);
}

test.describe('Explore search', () => {
  test('Back restores the results of the same Explore search', async ({
    page,
    actor,
    api,
    explorePage,
    collectionsPage,
  }) => {
    const owner = await actor('owner');
    const image = await owner.content.uploadImage({ isPublic: true });
    const other = await api.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    const main = await initial(
      page,
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    expect(main).toMatch(thumbnail(image));
    expect(main).not.toContain(other);
    await expect(explorePage.mediaFor(image)).toBeVisible();
    const url = page.url();
    const origin = await page.evaluate(() => performance.timeOrigin);

    await page.locator('a[href="/collections"]:visible').first().click();
    await expect(collectionsPage.heading).toBeVisible();
    const listings = captureFeedLoads(page);
    await page.goBack();

    await expect(page).toHaveURL(url);
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
    await expect(explorePage.searchInput).toHaveValue(displayName);
    await expect(explorePage.mediaFor(image)).toBeVisible();
    await expect(explorePage.mediaFor(other)).toHaveCount(0);
    expect(listings).toEqual([]);
  });

  test('shows the empty state for a term that matches nothing', async ({
    explorePage,
  }) => {
    await explorePage.goto();
    await explorePage.search('zzznonexistentqueryzzz');

    await expect(explorePage.feedItems).toHaveCount(0);
    await expect(explorePage.emptyState('no-results')).toBeVisible();
  });

  test('a search arrival loads the feed exactly once', async ({
    page,
    explorePage,
    api,
  }) => {
    await api.content.uploadImage({ isPublic: true });

    await arrival(page, explorePage);
    await expect(page).toHaveURL(/search=zzznonexistentqueryzzz&searchBy=user/);
  });

  test(
    'a plain arrival uses SSR then checks for missed posts once the stream opens',
    { tag: '@serial' },
    async ({ explorePage, api }) => {
      const image = await api.content.uploadImage({ isPublic: true });
      await unfiltered(explorePage, ExplorePage.URL, image);
    },
  );

  test(
    'a blank search in the url behaves like no search',
    { tag: '@serial' },
    async ({ page, explorePage, api }) => {
      const image = await api.content.uploadImage({ isPublic: true });

      for (const blank of ['%20%20', '']) {
        const listings = await unfiltered(
          explorePage,
          `/explore?search=${blank}&searchBy=user`,
          image,
        );
        await expect(explorePage.searchInput).toHaveValue('');
        await expect(explorePage.emptyState('no-results')).toHaveCount(0);
        await expect(explorePage.emptyState('nothing-shared')).toHaveCount(0);

        await expect
          .poll(
            () => {
              const params = new URL(page.url()).searchParams;
              return [params.get('search'), params.get('searchBy')];
            },
            { message: `search params for search=${blank}` },
          )
          .toEqual([null, null]);

        expect(listings).toHaveLength(1);
      }
    },
  );

  test('a search without a scope in the url loads once and gains the default scope', async ({
    page,
    explorePage,
    api,
  }) => {
    await api.content.uploadImage({ isPublic: true });

    const listings = captureFeedLoads(page);
    const main = await initial(page, '/explore?search=zzznonexistentqueryzzz');
    expect(main).toContain('No images found');
    await expect(explorePage.emptyState('no-results')).toBeVisible();
    await expect
      .poll(() => new URL(page.url()).searchParams.get('searchBy'))
      .toBe('user');

    const params = new URL(page.url()).searchParams;
    expect(params.get('search')).toBe('zzznonexistentqueryzzz');
    expect(params.get('searchBy')).toBe('user');

    expect(listings).toEqual([]);
  });

  test(
    'clearing a search from the url empties the field and the params and does not refilter',
    { tag: '@serial' },
    async ({ page, explorePage, api }) => {
      await api.content.uploadImage({ isPublic: true });

      await page.clock.install();
      const listings = await arrival(page, explorePage);
      await explorePage.clearSearchButton.click();

      await expect.poll(() => listings.length).toBe(1);
      await expect(explorePage.feedItems.first()).toBeVisible();
      await expect(explorePage.searchInput).toHaveValue('');
      await expect(explorePage.emptyState('no-results')).toHaveCount(0);

      await expect
        .poll(() => {
          const params = new URL(page.url()).searchParams;
          return [params.get('search'), params.get('searchBy')];
        })
        .toEqual([null, null]);

      await expectClearHolds(page, explorePage, listings);
    },
  );

  test(
    'the empty state clear button empties the field and the params and does not refilter',
    { tag: '@serial' },
    async ({ page, explorePage, api }) => {
      await api.content.uploadImage({ isPublic: true });

      await page.clock.install();
      const listings = await arrival(page, explorePage);
      await explorePage.emptyStateClearButton.click();

      await expect.poll(() => listings.length).toBe(1);
      await expect(explorePage.feedItems.first()).toBeVisible();
      await expect(explorePage.searchInput).toHaveValue('');
      await expect(explorePage.emptyState('no-results')).toHaveCount(0);

      await expect
        .poll(() => {
          const params = new URL(page.url()).searchParams;
          return [params.get('search'), params.get('searchBy')];
        })
        .toEqual([null, null]);

      await expectClearHolds(page, explorePage, listings);
    },
  );

  test(
    'clearing a typed search restores the feed and drops the params',
    { tag: '@serial' },
    async ({ page, explorePage, api }) => {
      await api.content.uploadImage({ isPublic: true });

      await explorePage.goto();
      await explorePage.feedItems.first().waitFor({ state: 'visible' });

      await explorePage.searchInput.fill('zzznonexistentqueryzzz');

      await expect(async () => {
        const params = new URL(page.url()).searchParams;
        expect(params.get('search')).toBe('zzznonexistentqueryzzz');
        expect(params.get('searchBy')).toBe('user');
        await expect(explorePage.feedItems).toHaveCount(0, { timeout: 1000 });
      }).toPass({ timeout: 15000 });

      const listings = captureFeedLoads(page);
      await explorePage.clearSearchButton.click();

      await expect.poll(() => listings.length).toBe(1);
      expect(listings[0]).not.toContain('searchTerm=');
      await expect(explorePage.feedItems.first()).toBeVisible();
      await expect(explorePage.searchInput).toHaveValue('');

      await expect
        .poll(() => {
          const params = new URL(page.url()).searchParams;
          return [params.get('search'), params.get('searchBy')];
        })
        .toEqual([null, null]);
    },
  );

  test('a typed term writes the search into the url', async ({
    page,
    explorePage,
    api,
  }) => {
    await api.content.uploadImage({ isPublic: true });

    await explorePage.goto();
    await explorePage.feedItems.first().waitFor({ state: 'visible' });

    await explorePage.searchInput.fill('zzznonexistentqueryzzz');

    await expect(async () => {
      const params = new URL(page.url()).searchParams;
      expect(params.get('search')).toBe('zzznonexistentqueryzzz');
      expect(params.get('searchBy')).toBe('user');
    }).toPass({ timeout: 15000 });

    await expect(explorePage.feedItems).toHaveCount(0);
    await expect(explorePage.searchInput).toBeFocused();
  });

  test('a term typed before the page hydrates survives and submits', async ({
    page,
    explorePage,
  }) => {
    const term = 'zzznonexistentqueryzzz';
    const listings = captureFeedLoads(page);
    await beforeMount(page, ExplorePage.URL, async () => {
      expect(listings).toHaveLength(0);
      await explorePage.searchInput.fill(term);
      await explorePage.searchInput.press('Enter');
    });

    await expect
      .poll(() => listings.some((url) => url.includes(`searchTerm=${term}`)))
      .toBe(true);
    await expect(explorePage.searchInput).toHaveValue(term);

    await expect
      .poll(() => {
        const params = new URL(page.url()).searchParams;
        return [params.get('search'), params.get('searchBy')];
      })
      .toEqual([term, 'user']);
  });

  test('a search typed while the viewer is open keeps post out of the real URL', async ({
    api,
    explorePage,
    page,
  }) => {
    await api.content.uploadImage({ isPublic: true });
    await explorePage.goto();
    await explorePage.openFirstItem();
    expect(explorePage.currentPost()).not.toBeNull();

    const term = `viewer-${Date.now()}`;
    const urls: URL[] = [];
    page.on('framenavigated', (frame) => {
      if (frame === page.mainFrame()) urls.push(new URL(frame.url()));
    });
    await explorePage.searchInput
      .first()
      .evaluate((input: HTMLInputElement, value) => {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
      }, term);

    await expect
      .poll(() => new URL(page.url()).searchParams.get('search'))
      .toBe(term);
    const searched = urls.filter((url) => url.searchParams.has('search'));
    expect(searched.length).toBeGreaterThan(0);
    for (const url of searched) {
      expect(url.searchParams.get('post'), url.href).toBeNull();
    }
  });
});
