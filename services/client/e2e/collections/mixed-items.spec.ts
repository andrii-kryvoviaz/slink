import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { ApiClient } from '@e2e/helpers/api';
import { captureListingRequests } from '@e2e/helpers/listingRequests';
import { MediaFeedPage, openers } from '@e2e/pages/MediaFeedPage';

const limits = { page: 2 } as const;

type Row = { id: string; position: number; resource?: { type: string } };

async function seed(api: ApiClient, count: number) {
  const id = await api.content.createCollection({
    name: `Mixed ${Date.now()}`,
  });
  const newest: string[] = [];
  for (let index = 0; index < count; index++) {
    const image = await api.content.uploadImage({ isPublic: false });
    await api.content.addImageToCollection(id, image);
    newest.unshift(image);
  }
  return { id, newest, path: `/api/feeds/${id}/items` };
}

test.describe('Collection items by type', { tag: '@sc-1223' }, () => {
  test.beforeEach(async ({ layoutControls }) => {
    await layoutControls.setSettingCookie(
      'collections',
      JSON.stringify({
        viewMode: 'grid',
        pageSize: limits.page,
        loadStrategy: 'load_more',
      }),
    );
  });

  test('draws nothing for a group and keeps the images of its page', async ({
    api,
    page,
  }) => {
    const { id, newest, path } = await seed(api, limits.page * 2);
    const name = `Group ${Date.now()}`;
    await page.route(
      (url) => url.pathname === path && url.searchParams.has('cursor'),
      async (route) => {
        const response = await route.fetch();
        const body: { data: Row[] } = await response.json();
        const [{ resource: _, ...placement }] = body.data;
        const group = { id: crypto.randomUUID(), name, itemCount: 1 };
        body.data.unshift({
          ...placement,
          id: crypto.randomUUID(),
          group,
        } as Row);
        await route.fulfill({ response, json: body });
      },
    );
    await page.goto(`/collection/${id}`);
    await expect(openers(page)).toHaveCount(limits.page);
    await page.getByRole('button', { name: 'Load More', exact: true }).click();

    await expect(openers(page)).toHaveCount(newest.length);
    const media = new MediaFeedPage(page);
    for (const image of newest) {
      await expect(media.cardFor(image)).toHaveCount(1);
    }
    await expect(page.getByText(name)).toHaveCount(0);
  });

  test('the viewer steps over an item whose type has no stage', async ({
    api,
    page,
  }) => {
    const { id, newest, path } = await seed(api, limits.page * 2);
    const [, before, skipped, after] = newest;
    await page.route(
      (url) => url.pathname === path && url.searchParams.has('cursor'),
      async (route) => {
        const response = await route.fetch();
        const body: { data: Row[] } = await response.json();
        const [{ resource }] = body.data;
        if (resource) {
          Object.assign(resource, {
            type: 'collection',
            collection: { name: 'Group', coverUrl: null, itemCount: 0 },
          });
        }
        await route.fulfill({ response, json: body });
      },
    );
    await page.goto(`/collection/${id}`);
    await page.getByRole('button', { name: 'Load More', exact: true }).click();
    await expect(openers(page)).toHaveCount(newest.length - 1);

    const media = new MediaFeedPage(page);
    await expect(media.cardFor(skipped)).toHaveCount(0);
    await openers(media.cardFor(before)).press('Enter');
    await expect(media.viewerClose).toBeFocused();
    await media.viewerNext.click();
    await expect.poll(() => media.currentPost()).toBe(after);
    await expect(
      media.viewer.locator(`[data-post-id="${after}"] img`).first(),
    ).toBeVisible();
    await expect(media.viewerNext).toBeDisabled();
    await media.prevItem();
    expect(media.currentPost()).toBe(before);
  });

  test('removing an item refills only the gap before the next full page', async ({
    api,
    page,
  }) => {
    const { id, newest, path } = await seed(api, limits.page * 3 + 1);
    await page.goto(`/collection/${id}`);
    const cards = openers(page);
    const more = page.getByRole('button', { name: 'Load More', exact: true });
    await expect(cards).toHaveCount(limits.page);
    await more.click();
    await expect(cards).toHaveCount(limits.page * 2);

    const requests = captureListingRequests(page, path);
    const sizes = () =>
      requests.map((url) => new URL(url).searchParams.get('limit'));
    const card = new MediaFeedPage(page).cardFor(newest[0]);
    await card.hover();
    await card.getByRole('button', { name: 'Collection item actions' }).click();
    await page
      .getByRole('menuitem', { name: 'Remove from Collection' })
      .click();
    await page.getByRole('button', { name: 'Remove', exact: true }).click();
    await expect(card).toHaveCount(0);
    await expect.poll(sizes).toEqual(['1']);
    await expect(cards).toHaveCount(limits.page * 2);

    await more.click();
    await expect(cards).toHaveCount(newest.length - 1);
    expect(sizes()).toEqual(['1', String(limits.page)]);
  });
});
