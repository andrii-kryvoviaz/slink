import { expect, test } from '@e2e/fixtures/auth.fixture';
import { clock } from '@e2e/helpers/format';
import { live } from '@e2e/helpers/ssr';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';

const file = 'sample.webm';
const strip = 'strip.webm';

const limits = { wheel: 120, drag: 150, volume: 0.5 } as const;

test.describe('Video controls in the post viewer', { tag: '@sc-1695' }, () => {
  test.use({ hasTouch: true, viewport: { width: 390, height: 640 } });

  test('stay inside the picture area, keep the item and keep the arrow keys', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    await owner.content.uploadImage({ isPublic: true });
    const id = await owner.content.uploadVideo(file, { isPublic: true });
    const newer = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    const item = explorePage.viewer.locator(`[data-post-id="${id}"]`);
    const player = new VideoPlayer(page, id);

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto(
      `/explore?search=${displayName}&searchBy=user&post=${newer}`,
    );
    await live(page);
    await explorePage.pressArrow('ArrowDown');
    await expect.poll(() => explorePage.currentPost()).toBe(id);

    await item.locator(player.play).press('Enter');

    for (const control of [player.pause, player.seek, player.enter]) {
      await expect(item.locator(control)).toBeInViewport({ ratio: 1 });
    }

    const session = await page.context().newCDPSession(page);
    const box = (await item.locator(player.mute).boundingBox())!;
    const from = { x: box.x + box.width / 2, y: box.y + box.height / 2 };
    await session.send('Input.dispatchTouchEvent', {
      type: 'touchStart',
      touchPoints: [from],
    });
    await session.send('Input.dispatchTouchEvent', {
      type: 'touchMove',
      touchPoints: [{ x: from.x, y: from.y - limits.drag }],
    });
    await session.send('Input.dispatchTouchEvent', {
      type: 'touchEnd',
      touchPoints: [],
    });
    await item.locator(player.mute).dispatchEvent('wheel', {
      deltaY: limits.wheel,
    });
    expect(explorePage.currentPost()).toBe(id);

    await explorePage.pressArrow('ArrowUp');

    expect(explorePage.currentPost()).toBe(newer);
    await session.detach();
  });

  test('keep the focus in the player after play', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    const id = await owner.content.uploadVideo(file, { isPublic: true });
    const item = explorePage.viewer.locator(`[data-post-id="${id}"]`);
    const player = new VideoPlayer(page, id);

    await page.goto(`/explore?post=${id}`);
    await live(page);
    await item.locator(player.play).press('Enter');

    await expect(item.locator(player.pause)).toBeFocused();

    await page.keyboard.press('Space');

    await expect(item.locator(player.play)).toBeFocused();
    await expect(explorePage.viewer).toBeVisible();
  });

  test('let Escape on the seek slider close the viewer', async ({
    actor,
    explorePage,
    page,
  }) => {
    const owner = await actor('owner');
    const id = await owner.content.uploadVideo(file, { isPublic: true });
    const item = explorePage.viewer.locator(`[data-post-id="${id}"]`);
    const player = new VideoPlayer(page, id);

    await page.goto(`/explore?post=${id}`);
    await live(page);
    await item.locator(player.play).click();
    await item.locator(player.seek).press('Escape');

    await expect(explorePage.viewer).toBeHidden();
  });
});

test.describe('Video controls on a phone', () => {
  test.use({
    hasTouch: true,
    isMobile: true,
    viewport: { width: 320, height: 640 },
  });

  test('stay inside the player of a very wide video', async ({ api, page }) => {
    const id = await api.content.uploadVideo(strip, { isPublic: true });
    const player = new VideoPlayer(page, id);

    await page.goto(`/info/${id}`);
    await live(page);
    for (const part of [player.play, player.time('0:30')]) {
      await expect(part).toBeInViewport({ ratio: 1 });
    }

    await player.play.tap();

    for (const control of [
      player.pause,
      player.mute,
      player.volume,
      player.seek,
      player.enter,
    ]) {
      await expect(control).toBeInViewport({ ratio: 1 });
    }
  });

  test('set the volume with a tap, but not while they are hidden', async ({
    api,
    page,
  }) => {
    const id = await api.content.uploadVideo(file, { isPublic: true });
    const player = new VideoPlayer(page, id);
    const slider = page
      .locator('[data-slot="slider"]')
      .filter({ has: player.volume });
    const bar = page.locator('[data-gestures="off"]', { has: slider });

    await page.goto(`/info/${id}`);
    await live(page);
    await player.play.tap();
    await slider.tap();

    await expect
      .poll(async () => (await player.state()).volume)
      .toBeCloseTo(limits.volume);
    expect((await player.state()).muted).toBe(false);

    await expect(bar.locator('xpath=..')).toHaveCSS('opacity', '0');
    const { x, y, height } = (await slider.boundingBox())!;
    await page.touchscreen.tap(x + 1, y + height / 2);

    await expect(bar.locator('xpath=..')).toHaveCSS('opacity', '1');
    expect((await player.state()).volume).toBeCloseTo(limits.volume);
  });
});

test.describe('Video poster on the media page', { tag: '@sc-1695' }, () => {
  test('is requested at the preview width', async ({ api, page }) => {
    const id = await api.content.uploadVideo(file, { isPublic: true });
    const player = new VideoPlayer(page, id);

    await page.goto(`/info/${id}`);

    await expect(player.preview).toBeVisible();
    await expect(player.preview).not.toHaveJSProperty('naturalWidth', 0);
  });
});

test.describe('Video details on the media page', { tag: '@sc-1695' }, () => {
  test('show the format, dimensions, size and duration before play', async ({
    api,
    page,
  }) => {
    const id = await api.content.uploadVideo(file, { isPublic: true });
    const { media } = await api.content.getMedia(id);
    const player = new VideoPlayer(page, id);

    await page.goto(`/info/${id}`);

    const details = page.getByText('WebM', { exact: true }).locator('xpath=..');

    await expect(player.play).toBeVisible();
    await expect(
      details.getByText(`${media.width}×${media.height}`, { exact: true }),
    ).toBeVisible();
    await expect(
      details.getByText(/^[\d.]+ (Bytes|KB|MB|GB|TB)$/),
    ).toBeVisible();
    await expect(
      details.getByText(clock(media.duration ?? 0), { exact: true }),
    ).toBeVisible();
  });
});
