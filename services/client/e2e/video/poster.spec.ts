import { expect, test } from '@e2e/fixtures/auth.fixture';
import { SseRecorder } from '@e2e/helpers/SseRecorder';
import { unique } from '@e2e/helpers/accounts';
import { topic } from '@e2e/helpers/explore';
import { waiting } from '@e2e/helpers/poster';
import { provisionUser } from '@e2e/helpers/provisioning';
import { paused } from '@e2e/helpers/scheduler';
import { live } from '@e2e/helpers/ssr';
import { BookmarksPage } from '@e2e/pages/BookmarksPage';
import { ExplorePage } from '@e2e/pages/ExplorePage';
import { HistoryPage } from '@e2e/pages/HistoryPage';
import { LayoutControls } from '@e2e/pages/LayoutControls';
import { MediaFeedPage, openers } from '@e2e/pages/MediaFeedPage';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';
import type { Locator, Page } from '@playwright/test';

const videos = {
  frameless: {
    file: 'frameless.mp4',
    duration: '0:01',
  },
  short: {
    file: 'sample.webm',
    duration: '1:15',
  },
} as const;

function posters(page: Page, ids: string[]) {
  const seen: string[] = [];
  page.on('request', (request) => {
    const { pathname } = new URL(request.url());
    if (!/\.(webp|jpe?g|png|avif)$/.test(pathname)) return;
    if (ids.some((id) => pathname.includes(id))) {
      seen.push(request.url());
    }
  });

  return seen;
}

async function expectPlaceholder(
  scope: Locator,
  duration: string,
  visible = true,
) {
  await expect(waiting(scope)).toBeVisible();
  await expect(scope.getByText(duration, { exact: true }).first()).toBeVisible({
    visible,
  });
  await expect(scope.getByText('Media unavailable')).toHaveCount(0);
}

test.describe(
  'Video without a poster',
  { tag: ['@serial', '@sc-2348'] },
  () => {
    test('shows a placeholder on every page without asking for the poster', async ({
      signIn,
    }) => {
      const ownerAccount = unique('posterless');
      const owner = await provisionUser(ownerAccount);
      const userAccount = unique('viewer');
      const user = await provisionUser(userAccount);
      const { displayName } = (await owner.users.getMe()).data;
      const upload = (isPublic: boolean, api = owner) =>
        api.content.uploadSample(videos.frameless.file, {
          isPublic,
          fileName: `${unique('frameless').username}.mp4`,
        });

      await paused(async () => {
        const shared = await upload(true);
        await user.content.bookmarkMedia(shared);
        const own = await upload(false, user);
        const collection = await user.content.createCollection({
          name: `Posterless ${Date.now()}`,
        });
        await user.content.addMediaToCollection(collection, own);
        const share = await user.shares.publishMediaShare(own);

        const page = await signIn(userAccount);
        const asked = posters(page, [shared, own]);
        const layout = new LayoutControls(page);
        const main = page.getByRole('main');
        const found = `${ExplorePage.URL}?search=${displayName}&searchBy=user`;
        const members = `/collection/${collection}`;
        const { duration } = videos.frameless;

        const tiles = [
          { setting: 'explore', mode: 'grid', url: found },
          { setting: 'explore', mode: 'list', url: found },
          { setting: 'history', mode: 'grid', url: HistoryPage.URL },
          { setting: 'history', mode: 'list', url: HistoryPage.URL },
          { setting: 'history', mode: 'table', url: HistoryPage.URL },
          { setting: 'bookmarks', mode: 'grid', url: BookmarksPage.URL },
          { setting: 'bookmarks', mode: 'list', url: BookmarksPage.URL },
          { setting: 'collections', mode: 'grid', url: members },
        ] as const;

        for (const { setting, mode, url } of tiles) {
          await test.step(`${setting} ${mode}`, async () => {
            await layout.setSettingCookie(
              setting,
              JSON.stringify({ viewMode: mode }),
            );
            await page.goto(url);
            await live(page);

            await expectPlaceholder(main, duration, mode !== 'table');
            await expect(
              main.getByRole('img', { name: 'Video', exact: true }),
            ).toHaveCount(1);
            expect(asked).toEqual([]);
          });
        }

        await test.step('post viewer', async () => {
          const feed = new MediaFeedPage(page);
          await page.goto(members);
          const opener = openers(feed.feedItems.first());
          await live(page, opener);
          await opener.press('Enter');

          await expectPlaceholder(feed.viewer, duration);
          expect(asked).toEqual([]);
        });

        for (const [name, url] of [
          ['media page', `/info/${own}`],
          ['share page', new URL(share.shareUrl).pathname],
        ]) {
          await test.step(name, async () => {
            await page.goto(url);
            await live(page);

            await expectPlaceholder(main, duration);
            await expect(new VideoPlayer(page, own).play).toBeVisible();
            expect(asked).toEqual([]);
          });
        }
      });
    });
  },
);

test.describe(
  'Video whose poster is being made',
  { tag: ['@serial', '@sc-2348'] },
  () => {
    test('gets its poster on Explore without a reload, then on its pages', async ({
      signIn,
    }) => {
      const account = unique('pending');
      const owner = await provisionUser(account);
      const { displayName } = (await owner.users.getMe()).data;
      const page = await signIn(account);
      const explore = new ExplorePage(page);
      const stream = new SseRecorder(page);
      const main = page.getByRole('main');
      const loads: string[] = [];

      const id = await paused(async () => {
        const id = await owner.content.uploadVideo(videos.short.file, {
          isPublic: true,
          pending: true,
        });
        const { data } = await owner.content.getMediaResponse(id);
        expect(data).toMatchObject({ media: { poster: 'pending' } });

        await page.goto(
          `${ExplorePage.URL}?search=${displayName}&searchBy=user`,
        );
        await live(page);
        await expectPlaceholder(main, videos.short.duration);
        await stream.subscribe(topic);
        page.on('load', () => loads.push(page.url()));

        return id;
      });

      await stream.waitForEvent(
        topic,
        (event) =>
          event.event === 'resource_updated' &&
          event.resource?.id === id &&
          event.resource.media?.poster === 'ready',
      );
      const poster = explore.cardFor(id).locator(`img[src*="${id}"]`).first();
      await expect
        .poll(() =>
          poster.evaluate((node: HTMLImageElement) => node.naturalWidth),
        )
        .toBeGreaterThan(0);
      await expect(waiting(main)).toHaveCount(0);
      expect(loads).toEqual([]);

      const share = await owner.shares.publishMediaShare(id);

      await page.goto(`/info/${id}`);
      await expect(new VideoPlayer(page, id).poster).toBeVisible();

      await page.goto(new URL(share.shareUrl).pathname);
      const still = page
        .locator(`img[src*="/media/${id}.webp"]`)
        .filter({ visible: true })
        .first();
      await expect(still).toBeVisible();
      await expect(still).not.toHaveJSProperty('naturalWidth', 0);
    });
  },
);
