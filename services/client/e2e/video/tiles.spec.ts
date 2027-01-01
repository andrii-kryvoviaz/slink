import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { originals } from '@e2e/helpers/originals';
import { type Frame, expectTile, frame, overlay } from '@e2e/helpers/poster';
import { provisionUser } from '@e2e/helpers/provisioning';
import { live } from '@e2e/helpers/ssr';
import { BookmarksPage } from '@e2e/pages/BookmarksPage';
import { CollectionPage } from '@e2e/pages/CollectionPage';
import { ExplorePage } from '@e2e/pages/ExplorePage';
import { HistoryPage } from '@e2e/pages/HistoryPage';
import { LayoutControls } from '@e2e/pages/LayoutControls';
import { MediaFeedPage, openers } from '@e2e/pages/MediaFeedPage';
import type { Locator, Route } from '@playwright/test';

const timing = { step: 1000, viewer: 15000 } as const;

const videos = {
  short: { file: 'sample.webm', duration: '1:15' },
  long: { file: 'long.webm', duration: '1:02:05' },
} as const;

const image = (id: string) =>
  new RegExp(`/${id}\\.(webp|jpe?g|png|avif)(\\?|$)`);

const missing = (route: Route) => route.fulfill({ status: 404 });

const badges = (tile: Locator, area: Frame, duration: string) => async () =>
  (await overlay(tile, area, duration)).badges;

const marks = (tile: Locator, area: Frame, duration: string) => async () =>
  (await overlay(tile, area, duration)).marks;

test.describe('Video tiles', { tag: '@sc-1689' }, () => {
  test('show the poster, duration and play mark on every page without counting a view', async ({
    actor,
    signIn,
  }) => {
    const account = unique('tiles');
    const user = await provisionUser(account);
    const owner = await actor('video');
    const { displayName } = (await owner.users.getMe()).data;

    const shared = await owner.content.uploadVideo(videos.short.file, {
      isPublic: true,
    });
    await user.content.bookmarkMedia(shared);
    const own = await user.content.uploadVideo(videos.short.file);
    const alt = `Teal test card ${Date.now()}`;
    await user.content.updateMedia(own, { alt });
    const collection = await user.content.createCollection({
      name: `Videos ${Date.now()}`,
    });
    await user.content.addMediaToCollection(collection, own);

    const page = await signIn(account);
    const requested = originals(page, shared, own);
    const layout = new LayoutControls(page);
    const explore = new ExplorePage(page);
    const history = new HistoryPage(page);
    const bookmarks = new BookmarksPage(page);
    const items = new MediaFeedPage(page);
    const found = `${ExplorePage.URL}?search=${displayName}&searchBy=user`;
    const members = `/collection/${collection}`;

    const published = { id: shared, alt: '' };
    const uploaded = { id: own, alt };

    const places = [
      {
        setting: 'explore',
        mode: 'grid',
        badges: 1,
        url: found,
        video: published,
        tile: explore.cardFor(shared),
      },
      {
        setting: 'explore',
        mode: 'list',
        badges: 1,
        url: found,
        video: published,
        tile: explore.rowFor(shared),
      },
      {
        setting: 'history',
        mode: 'grid',
        badges: 1,
        url: HistoryPage.URL,
        video: uploaded,
        tile: history.cardFor(own),
      },
      {
        setting: 'history',
        mode: 'list',
        badges: 1,
        url: HistoryPage.URL,
        video: uploaded,
        tile: history.cardFor(own),
      },
      {
        setting: 'history',
        mode: 'table',
        badges: 0,
        url: HistoryPage.URL,
        video: uploaded,
        tile: history.tableRowFor(own),
      },
      {
        setting: 'bookmarks',
        mode: 'grid',
        badges: 1,
        url: BookmarksPage.URL,
        video: published,
        tile: bookmarks.cardFor(shared),
      },
      {
        setting: 'bookmarks',
        mode: 'list',
        badges: 1,
        url: BookmarksPage.URL,
        video: published,
        tile: bookmarks.rowFor(shared),
      },
      {
        setting: 'collections',
        mode: 'grid',
        badges: 1,
        url: members,
        video: uploaded,
        tile: items.cardFor(own),
      },
    ] as const;

    for (const { setting, mode, badges, url, video, tile } of places) {
      await test.step(`${setting} ${mode}`, async () => {
        await layout.setSettingCookie(
          setting,
          JSON.stringify({ viewMode: mode }),
        );
        expect((await owner.content.getMedia(shared)).views).toBe(0);
        expect((await user.content.getMedia(own)).views).toBe(0);

        await page.goto(url);

        const poster = tile.locator(`img[src*="${video.id}"]`).first();
        await expect(poster).toHaveAttribute('src', image(video.id));
        await expect(poster).toHaveAttribute('alt', video.alt);
        await expectTile(tile, poster, video.id, videos.short.duration, badges);
        await tile.hover();
        await expect(tile.locator('video')).toHaveCount(0);
        await expect(page.getByText(bookmarks.unavailableText)).toHaveCount(0);

        expect(requested).toEqual([]);
        expect((await owner.content.getMedia(shared)).views).toBe(0);
        expect((await user.content.getMedia(own)).views).toBe(0);
      });
    }
  });

  test('show hours in the duration from an hour on', async ({
    api,
    historyPage,
  }) => {
    const id = await api.content.uploadVideo(videos.long.file);

    await historyPage.useGridView();
    await historyPage.goto();

    const tile = historyPage.cardFor(id);
    await expect(tile.locator(`img[src*="${id}"]`)).toHaveCount(1);
    const area = await frame(tile, id);
    await expect.poll(badges(tile, area, videos.long.duration)).toBe(1);
  });

  test('keep the duration and play mark when the poster cannot load', async ({
    api,
    historyPage,
    page,
    hold,
  }) => {
    const picture = await api.content.uploadImage();
    const video = await api.content.uploadVideo(videos.short.file);
    const address = (id: string) => (url: URL) => image(id).test(url.pathname);
    await page.route(address(picture), missing);
    await page.route(address(video), missing);
    const posters = await hold(
      (url) => address(picture)(url) || address(video)(url),
      'GET',
      { every: true },
    );
    const tile = historyPage.cardFor(video);
    const plain = historyPage.cardFor(picture);
    const { duration } = videos.short;

    await historyPage.useGridView();
    await page.goto(HistoryPage.URL, { waitUntil: 'domcontentloaded' });
    await live(page);

    await expect(tile.locator(`img[src*="${video}"]`)).toHaveCount(1);
    await expect(plain.locator(`img[src*="${picture}"]`)).toHaveCount(1);

    const area = await frame(tile, video);
    const control = await frame(plain, picture);
    const added = async () =>
      (await marks(tile, area, duration)()) -
      (await marks(plain, control, duration)());

    await expect.poll(badges(tile, area, duration)).toBe(1);
    await expect.poll(added).toBeGreaterThan(0);

    await posters.started;
    posters.release();

    await expect(plain.getByText('Media unavailable')).toBeVisible();
    await expect(tile.getByText('Media unavailable')).toBeVisible();
    await expect.poll(badges(tile, area, duration)).toBe(1);
    await expect.poll(added).toBeGreaterThan(0);
  });

  test('open in the viewer between two images', async ({
    api,
    page,
    layoutControls,
  }) => {
    const collection = await api.content.createCollection({
      name: `Viewer ${Date.now()}`,
    });
    const older = await api.content.uploadImage();
    const video = await api.content.uploadVideo(videos.short.file);
    const newer = await api.content.uploadImage();
    for (const id of [older, video, newer]) {
      await api.content.addMediaToCollection(collection, id);
    }
    const requested = originals(page, video);
    const media = new MediaFeedPage(page);
    const opener = openers(media.cardFor(newer));

    await layoutControls.setSettingCookie(
      'collections',
      JSON.stringify({ viewMode: 'grid' }),
    );
    await new CollectionPage(page).goto(collection);
    await live(page, opener);
    await opener.press('Enter');
    await expect(media.viewerClose).toBeFocused();

    await media.viewerNext.click();
    await expect.poll(() => media.currentPost()).toBe(video);
    const poster = media.viewer
      .locator(`[data-post-id="${video}"] img[src*="${video}"]`)
      .first();
    await expect(poster).toHaveAttribute('src', image(video));
    await expect(poster).toBeVisible();

    await expect(async () => {
      if (media.currentPost() !== older) {
        await media.viewerNext.click({ timeout: timing.step });
      }
      await expect
        .poll(() => media.currentPost(), { timeout: timing.step })
        .toBe(older);
    }).toPass({ timeout: timing.viewer });
    expect(requested).toEqual([]);
  });
});
