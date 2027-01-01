import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { ApiClient } from '@e2e/helpers/api';
import { bytes } from '@e2e/helpers/format';
import { originals } from '@e2e/helpers/originals';
import { live } from '@e2e/helpers/ssr';
import { CommentSection } from '@e2e/pages/CommentSection';
import type { MediaFeedPage } from '@e2e/pages/MediaFeedPage';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';
import type { Locator } from '@playwright/test';
import { readFile } from 'fs/promises';

const file = 'sample.webm';

const limits = {
  start: 10,
  watched: 30,
  drag: 60,
  rise: 150,
  wheel: 120,
  presses: 5,
} as const;
const timing = { play: 15000 } as const;
const swipe = { x: 180, from: 240, to: 90 } as const;

async function found(owner: ApiClient) {
  const { displayName } = (await owner.users.getMe()).data;
  return `/explore?search=${displayName}&searchBy=user`;
}

const slide = (media: MediaFeedPage, id: string) =>
  media.viewer.locator(`[data-post-id="${id}"]`);

const current = (video: Locator) =>
  video.evaluate((node: HTMLVideoElement) => node.currentTime);

const paused = (video: Awaited<ReturnType<Locator['elementHandle']>>) =>
  video!.evaluate((node) => (node as HTMLVideoElement).paused);

async function start(scope: Locator, player: VideoPlayer) {
  await scope.locator(player.play).click();
  await expect(scope.locator(player.pause)).toBeVisible();
  await expect
    .poll(() => current(scope.locator(player.video)), { timeout: timing.play })
    .toBeGreaterThan(0);
}

async function poster(scope: Locator, player: VideoPlayer) {
  await expect(scope.locator(player.play)).toBeVisible();
  await expect(scope.locator(player.preview)).toBeVisible();
  await expect(scope.locator(player.preview)).not.toHaveJSProperty(
    'naturalWidth',
    0,
  );
}

type Actors = { api: ApiClient; owner: ApiClient };
type Seed = { id: string; author: ApiClient; url: string };

async function published({ owner }: Actors): Promise<Seed> {
  const id = await owner.content.uploadVideo(file, { isPublic: true });
  return { id, author: owner, url: await found(owner) };
}

const feeds = {
  explore: { setting: 'explore', seed: published },
  bookmarks: {
    setting: 'bookmarks',
    seed: async (actors: Actors): Promise<Seed> => {
      const seeded = await published(actors);
      await actors.api.content.bookmarkMedia(seeded.id);
      return { ...seeded, url: '/bookmarks' };
    },
  },
  'a collection': {
    setting: 'collections',
    seed: async (actors: Actors): Promise<Seed> => {
      const seeded = await published(actors);
      const { content } = actors.owner;
      const collection = await content.createCollection({
        name: `Viewer ${Date.now()}`,
      });
      await content.addMediaToCollection(collection, seeded.id);
      await content.setMediaVisibility([collection], true);
      return { ...seeded, url: `/collection/${collection}` };
    },
  },
} as const;

test.describe('Video in the post viewer', { tag: '@sc-1695' }, () => {
  for (const [title, { setting, seed }] of Object.entries(feeds)) {
    test(`waits for play after a video is opened from ${title}`, async ({
      actor,
      api,
      explorePage,
      layoutControls,
      page,
    }) => {
      const { id, author, url } = await seed({
        api,
        owner: await actor('owner'),
      });
      const requested = originals(page, id);
      const player = new VideoPlayer(page, id);
      const item = slide(explorePage, id);
      const opener = explorePage
        .cardFor(id)
        .getByRole('button', { name: /^View / });

      await layoutControls.setSettingCookie(
        setting,
        JSON.stringify({ viewMode: 'grid' }),
      );
      await page.goto(url);
      await live(page, opener);
      await opener.click();

      await expect.poll(() => explorePage.currentPost()).toBe(id);
      await poster(item, player);
      expect(requested).toEqual([]);
      expect((await author.content.getMedia(id)).views).toBe(0);

      await start(item, player);

      expect(await current(item.locator(player.video))).toBeLessThan(
        limits.start,
      );
      await expect
        .poll(async () => (await author.content.getMedia(id)).views)
        .toBe(1);
    });
  }

  test('stops the video that is left and fetches only the poster of the next one', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    const following = await owner.content.uploadVideo(file, { isPublic: true });
    const first = await owner.content.uploadVideo(file, { isPublic: true });
    const requested = originals(page, following);
    const item = slide(explorePage, first);
    const next = slide(explorePage, following);
    const player = new VideoPlayer(page, first);
    const other = new VideoPlayer(page, following);
    const preview = next.locator(`img[src*="${following}.webp"]`).first();

    await page.goto(`${await found(owner)}&post=${first}`);
    await live(page);
    await expect(preview).toBeAttached();
    await expect(preview).not.toHaveJSProperty('naturalWidth', 0);
    await start(item, player);
    const left = await item.locator(player.video).elementHandle();
    await item.locator(player.video).evaluate((node: HTMLVideoElement, at) => {
      node.currentTime = at;
    }, limits.watched);
    expect(requested).toEqual([]);

    await item.locator(player.pause).focus();
    await explorePage.pressArrow('ArrowDown');

    expect(explorePage.currentPost()).toBe(following);
    await expect.poll(() => paused(left)).toBe(true);
    await poster(next, other);
    expect(requested).toEqual([]);

    await explorePage.prevItem();

    await poster(item, player);
    await expect(item.locator(player.pause)).toHaveCount(0);

    await start(item, player);
    expect(await current(item.locator(player.video))).toBeLessThan(
      limits.start,
    );
    const again = await item.locator(player.video).elementHandle();
    await explorePage.closeViewer();

    await expect.poll(() => paused(again)).toBe(true);
  });

  test('keeps the viewer open when Escape is pressed in fullscreen', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    const id = await owner.content.uploadVideo(file, { isPublic: true });
    const item = slide(explorePage, id);
    const player = new VideoPlayer(page, id);
    const filled = () =>
      item
        .locator(player.video)
        .evaluate((video) =>
          Boolean(document.fullscreenElement?.contains(video)),
        );

    await page.goto(`${await found(owner)}&post=${id}`);
    await live(page);
    await start(item, player);
    await item.locator(player.enter).click();
    await expect.poll(filled).toBe(true);

    await page.keyboard.press('Escape');
    await page.evaluate(async () => {
      if (document.fullscreenElement) await document.exitFullscreen();
    });

    await expect(item.locator(player.enter)).toBeVisible();
    await expect(explorePage.viewer).toBeVisible();
    expect(explorePage.currentPost()).toBe(id);

    await page.keyboard.press('Escape');

    await expect(explorePage.viewer).toBeHidden();
  });

  test('stays on the playing video when the wheel or an arrow key is used in fullscreen', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    await owner.content.uploadImage({ isPublic: true });
    const id = await owner.content.uploadVideo(file, { isPublic: true });
    const newer = await owner.content.uploadImage({ isPublic: true });
    const item = slide(explorePage, id);
    const player = new VideoPlayer(page, id);
    const video = item.locator(player.video);
    const seek = item.locator(player.seek);
    const kept = async (action: string) => {
      const before = await current(video);
      await expect.poll(() => current(video)).toBeGreaterThan(before + 1);
      expect(explorePage.currentPost(), action).toBe(id);
      expect(
        await video.evaluate((node: HTMLVideoElement) => ({
          fullscreen: Boolean(document.fullscreenElement?.contains(node)),
          paused: node.paused,
        })),
        action,
      ).toEqual({ fullscreen: true, paused: false });
    };

    await page.goto(`${await found(owner)}&post=${id}`);
    await live(page);
    await start(item, player);
    await item.locator(player.enter).click();
    await expect(item.locator(player.exit)).toBeVisible();

    await video.hover();
    for (const delta of [limits.wheel, -limits.wheel]) {
      await page.mouse.wheel(0, delta);
      await kept(`wheel ${delta}`);
    }
    for (const key of [
      'ArrowRight',
      'ArrowLeft',
      'ArrowDown',
      'ArrowUp',
    ] as const) {
      await page.keyboard.press(key);
      await kept(key);
    }

    const position = await player.value(seek);
    for (let press = 0; press < limits.presses; press++) {
      await seek.press('ArrowRight');
    }
    await expect
      .poll(() => current(video))
      .toBeGreaterThanOrEqual(position + limits.presses);
    await kept('seek');

    await item.locator(player.exit).click();
    await expect(item.locator(player.enter)).toBeVisible();
    await explorePage.pressArrow('ArrowUp');

    expect(explorePage.currentPost()).toBe(newer);
  });

  test.describe('Seek slider', () => {
    test.use({ hasTouch: true, viewport: { width: 390, height: 844 } });

    test('takes drags, the wheel and arrow keys without changing the item', async ({
      actor,
      explorePage,
      page,
    }) => {
      const owner = await actor('owner');
      await owner.content.uploadImage({ isPublic: true });
      const id = await owner.content.uploadVideo(file, { isPublic: true });
      const newer = await owner.content.uploadImage({ isPublic: true });
      const item = slide(explorePage, id);
      const player = new VideoPlayer(page, id);
      const seek = item.locator(player.seek);
      const time = () => current(item.locator(player.video));

      await page.emulateMedia({ reducedMotion: 'reduce' });
      await page.goto(`${await found(owner)}&post=${newer}`);
      await live(page);
      await expect(explorePage.viewer).toBeVisible();

      const session = await page.context().newCDPSession(page);
      const touch = (
        type: 'touchStart' | 'touchMove' | 'touchEnd',
        ...touchPoints: { x: number; y: number }[]
      ) => session.send('Input.dispatchTouchEvent', { type, touchPoints });
      const drag = async (
        from: { x: number; y: number },
        to: { x: number; y: number },
      ) => {
        await touch('touchStart', from);
        await touch('touchMove', to);
        await touch('touchEnd');
      };

      await drag({ x: swipe.x, y: swipe.from }, { x: swipe.x, y: swipe.to });
      await expect.poll(() => explorePage.currentPost()).toBe(id);

      await start(item, player);
      await item.locator(player.pause).click();
      await expect(item.locator(player.play)).toBeVisible();
      await seek.scrollIntoViewIfNeeded();
      const box = await seek.boundingBox();
      const thumb = {
        x: box!.x + box!.width / 2,
        y: box!.y + box!.height / 2,
      };
      const before = await time();

      await drag(thumb, {
        x: thumb.x + limits.drag,
        y: thumb.y - limits.rise,
      });

      await expect.poll(time).toBeGreaterThan(before);
      expect(explorePage.currentPost()).toBe(id);

      for (const key of [
        'ArrowRight',
        'ArrowLeft',
        'ArrowUp',
        'ArrowDown',
      ] as const) {
        const position = await time();
        await seek.press(key);
        await expect.poll(time, { message: key }).not.toBe(position);
        expect(explorePage.currentPost(), key).toBe(id);
      }

      await seek.dispatchEvent('wheel', { deltaY: limits.wheel });
      await explorePage.viewerClose.focus();
      await explorePage.pressArrow('ArrowUp');

      expect(explorePage.currentPost()).toBe(newer);
      await session.detach();
    });
  });

  test('keeps the details of a video on its media page and its comments in the viewer', async ({
    actor,
    api,
    mediaInfoPage,
    page,
  }) => {
    const id = await api.content.uploadVideo(file, { isPublic: true });
    const tag = `video-${Date.now()}`;
    await api.content.tagMedia(id, await api.content.createTag(tag));
    const collection = await api.content.createCollection({
      name: `Details ${Date.now()}`,
    });
    await api.content.addMediaToCollection(collection, id);
    const other = await actor('bookmarker');
    await other.content.bookmarkMedia(id);
    const comment = `Seen it ${Date.now()}`;
    await other.content.createComment(id, comment);

    await mediaInfoPage.goto(id);
    await live(page);

    await expect(new VideoPlayer(page, id).play).toBeVisible();
    await expect(mediaInfoPage.tagLink(tag)).toBeVisible();
    await expect(mediaInfoPage.collectionLink(collection)).toBeVisible();
    await expect(
      page.getByRole('button', { name: /^Bookmarked By 1 person/i }),
    ).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Comments' })).toHaveCount(
      0,
    );

    await page.goto(`/explore?post=${id}`);

    await expect(new CommentSection(page, id).row(comment)).toBeVisible();
  });

  test('shows the dimensions, format and size of a video on its media page', async ({
    api,
    mediaInfoPage,
    page,
  }) => {
    const id = await api.content.uploadVideo(file);
    const { media } = await api.content.getMedia(id);
    const content = page.locator('main').first();

    await mediaInfoPage.goto(id);
    await live(page);

    const player = new VideoPlayer(page, id);
    await expect(player.play).toBeVisible();
    await expect(player.preview).toBeVisible();
    for (const fact of [
      `${media.width}×${media.height}`,
      /^webm$/i,
      bytes(media.size),
    ]) {
      await expect(content.getByText(fact, { exact: true })).toBeVisible();
    }
  });

  test('downloads the original of a video from its media page and the viewer', async ({
    api,
    explorePage,
    page,
  }) => {
    const id = await api.content.uploadVideo(file, { isPublic: true });
    const places = [
      { url: `/info/${id}`, scope: page.locator('body') },
      { url: `/explore?post=${id}`, scope: slide(explorePage, id) },
    ];

    for (const { url, scope } of places) {
      await page.goto(url);
      await live(page);
      const link = scope.getByRole('link', { name: /^Download/i });
      await expect(link).toBeVisible();
      await expect(link).not.toHaveAccessibleName(/image/i);
      const href = (await link.getAttribute('href')) ?? '';
      expect(href).toContain(`${id}.webm`);

      const [saved] = await Promise.all([
        page.waitForEvent('download'),
        link.click(),
      ]);
      const original = await page.request.get(href);

      expect(saved.suggestedFilename()).toMatch(/\.webm$/);
      expect(original.headers()['content-type']).toBe('video/webm');
      expect(await readFile(await saved.path())).toEqual(await original.body());
    }
  });

  test(
    'keeps the license of a video and offers no size, format or filter control',
    { tag: '@serial' },
    async ({ api, explorePage, mediaInfoPage, page, settingsApi }) => {
      await settingsApi.set('media', { enableLicensing: true });
      const picture = await api.content.uploadImage({ isPublic: true });
      const id = await api.content.uploadVideo(file, { isPublic: true });
      const item = slide(explorePage, id);
      const player = new VideoPlayer(page, id);
      const controls = [
        page.getByRole('heading', { name: 'Resize', exact: true }),
        page.getByRole('heading', { name: 'Format', exact: true }),
        page.getByRole('radiogroup', { name: /format selection/i }),
        page.getByRole('button', { name: 'Filter', exact: true }),
      ];

      await mediaInfoPage.goto(picture);
      await live(page);
      for (const control of controls) {
        await expect(control).toBeVisible();
      }

      await mediaInfoPage.goto(id);
      await live(page);
      await expect(player.play).toBeVisible();
      await expect(mediaInfoPage.licenseTrigger).toBeVisible();
      for (const control of controls) {
        await expect(control).toHaveCount(0);
      }

      const saved = page.waitForResponse(
        (response) =>
          response.request().method() === 'PATCH' &&
          new URL(response.url()).pathname === `/api/media/${id}`,
      );
      await mediaInfoPage.selectLicense('CC BY-SA');
      expect((await saved).ok()).toBe(true);

      await page.goto(`/explore?post=${id}`);

      await expect(item.locator(player.play)).toBeVisible();
      await expect(
        item.getByRole('button', { name: 'Licensed under CC BY-SA' }),
      ).toBeVisible();
    },
  );
});
