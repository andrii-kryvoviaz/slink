import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { ApiClient } from '@e2e/helpers/api';
import { items } from '@e2e/helpers/explore';
import { captureListingRequests } from '@e2e/helpers/listingRequests';
import type { ExplorePage } from '@e2e/pages/ExplorePage';
import type { LayoutControls } from '@e2e/pages/LayoutControls';
import type { Page } from '@playwright/test';

const limits = { page: 12, request: 100, uploads: 6 } as const;
const timing = { feed: 15000, large: 180000 } as const;

async function publish(owner: ApiClient, count: number) {
  for (let done = 0; done < count; done += limits.uploads) {
    const size = Math.min(limits.uploads, count - done);
    await Promise.all(
      Array.from({ length: size }, () =>
        owner.content.uploadImage({ isPublic: true }),
      ),
    );
  }
}

async function stall(page: Page) {
  const gate = Promise.withResolvers<void>();
  await page.route(
    (url) =>
      url.pathname === '/sse' &&
      url.searchParams.get('topic') === 'public-feed',
    async (route) => {
      await gate.promise;
      await route.continue();
    },
    { times: 1 },
  );
  return gate.resolve;
}

async function load(
  explore: ExplorePage,
  controls: LayoutControls,
  pages: number,
) {
  await controls.setSettingCookie(
    'explore',
    JSON.stringify({ viewMode: 'list' }),
  );
  await explore.goto();
  await expect(explore.listRows).toHaveCount(limits.page);
  for (let page = 2; page <= pages; page++) {
    await more(explore).click();
    await expect(explore.listRows).toHaveCount(limits.page * page);
  }
}

function more(explore: ExplorePage) {
  return explore.page.getByRole('button', { name: 'Load More', exact: true });
}

const sizes = (requests: string[]) =>
  requests.map((url) => Number(new URL(url).searchParams.get('limit')));

test.describe(
  'Explore paging around live reads',
  { tag: ['@serial', '@sc-1223'] },
  () => {
    test('catches up and refills with more than one hundred loaded images', async ({
      page,
      actor,
      explorePage,
      layoutControls,
    }) => {
      test.setTimeout(timing.large);
      const owner = await actor('owner');
      const pages = Math.ceil((limits.request + 1) / limits.page);
      const loaded = pages * limits.page;
      await publish(owner, loaded + 2);
      const release = await stall(page);
      const requests = captureListingRequests(page);
      try {
        await load(explorePage, layoutControls, pages);
        const before = await explorePage.rowIds();
        const added = await owner.content.uploadImage({ isPublic: true });
        requests.length = 0;
        release();
        await expect
          .poll(() => explorePage.rowIds(), { timeout: timing.feed })
          .toEqual([added, ...before]);
        expect(requests.length).toBeGreaterThan(0);

        await owner.content.setMediaVisibility([added], false);
        await expect(explorePage.rowFor(added)).toHaveCount(0);
        await expect(explorePage.listRows).toHaveCount(loaded + 1);
        const after = await explorePage.rowIds();
        expect(after.slice(0, loaded)).toEqual(before);
        expect(Math.max(...sizes(requests))).toBeLessThanOrEqual(
          limits.request,
        );
      } finally {
        release();
      }
    });

    test('loads one page after a catch-up of two and refills only the gap', async ({
      page,
      actor,
      explorePage,
      layoutControls,
    }) => {
      const owner = await actor('owner');
      await publish(owner, limits.page * 3 + 2);
      const release = await stall(page);
      try {
        await load(explorePage, layoutControls, 2);
        const caught = page.waitForResponse((response) => {
          const url = new URL(response.url());
          return url.pathname === items && !url.searchParams.has('cursor');
        });
        release();
        const response = await caught;
        expect(sizes([response.url()])).toEqual([limits.page * 2]);
        await response.finished();
      } finally {
        release();
      }

      const requests = captureListingRequests(page);
      await expect(more(explorePage)).toBeEnabled();
      await more(explorePage).click();
      await expect(explorePage.listRows).toHaveCount(limits.page * 3);
      expect(sizes(requests)).toEqual([limits.page]);

      requests.length = 0;
      const [removed] = await explorePage.rowIds();
      await owner.content.setMediaVisibility([removed], false);
      await expect(explorePage.rowFor(removed)).toHaveCount(0);
      await expect(explorePage.listRows).toHaveCount(limits.page * 3);
      expect(sizes(requests)).toEqual([1]);
    });
  },
);
