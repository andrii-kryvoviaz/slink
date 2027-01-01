import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { ApiClient } from '@e2e/helpers/api';
import { clock } from '@e2e/helpers/format';
import { sample } from '@e2e/helpers/sample';
import { live } from '@e2e/helpers/ssr';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';
import type { Page } from '@playwright/test';
import { randomBytes } from 'crypto';
import fs from 'fs';

const box = Buffer.from([0, 0, 0, 24, ...Buffer.from('free')]);

const fixtures = {
  webm: {
    file: 'player.webm',
    type: 'video/webm',
    padding: Buffer.from([0xec, 0x90]),
  },
  mp4: { file: 'hevc.mp4', type: 'video/mp4', padding: box },
  mov: { file: 'quicktime.mov', type: 'video/quicktime', padding: box },
  mkv: {
    file: 'player.mkv',
    type: 'video/matroska',
    padding: Buffer.from([0xec, 0x90]),
  },
} as const;

const duration = { seconds: 75.4, text: '1:15' } as const;
const limits = { presses: 200, seek: 0.7, volume: 0.5 } as const;
const timing = { play: 15000 } as const;

type Extension = keyof typeof fixtures;

async function upload(api: ApiClient, file: Blob, fileName: string) {
  const prefer = (choice: 'keep' | 'default') =>
    api.preferences.updatePreferences({
      'image.stripExifMetadataOverride': choice,
    });

  await prefer('keep');
  try {
    return await api.content.uploadImage({ file, fileName });
  } finally {
    await prefer('default');
  }
}

async function open(page: Page, api: ApiClient, extension: Extension) {
  const { file, type, padding } = fixtures[extension];
  const bytes = Buffer.concat([sample(file), padding, randomBytes(16)]);
  const id = await upload(
    api,
    new Blob([Uint8Array.from(bytes)], { type }),
    `e2e-${randomBytes(6).toString('hex')}.${extension}`,
  );
  await api.content.awaitPoster(id);

  const original = `${id}.${extension}`;
  const requests: string[] = [];
  page.on('request', (request) => {
    if (new URL(request.url()).pathname.endsWith(original)) {
      requests.push(request.url());
    }
  });

  await page.goto(`/info/${id}`);
  await live(page);

  return {
    id,
    original,
    requests,
    size: bytes.length,
    player: new VideoPlayer(page, id),
  };
}

const named = (page: Page, type: string) =>
  page.evaluate(
    (name) => document.createElement('video').canPlayType(name),
    type,
  );

async function start(player: VideoPlayer) {
  await player.play.click();
  await expect
    .poll(() => player.current(), { timeout: timing.play })
    .toBeGreaterThan(1);
}

test.describe('Video player on the media page', { tag: '@sc-1693' }, () => {
  test('waits for play before it requests the original or counts a view', async ({
    api,
    page,
  }) => {
    const loaded: string[] = [];
    page.on('response', (response) => {
      if (response.status() === 200) {
        loaded.push(new URL(response.url()).pathname);
      }
    });
    const { id, original, requests, player } = await open(page, api, 'webm');

    await expect(player.play).toBeVisible();
    await expect(player.poster).toBeVisible();
    await expect
      .poll(() => loaded.some((pathname) => pathname.endsWith(`${id}.webp`)))
      .toBe(true);
    await expect(player.time(duration.text)).toBeVisible();
    expect(requests).toEqual([]);
    expect((await api.content.getMedia(id)).views).toBe(0);

    const [ranged] = await Promise.all([
      page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname.endsWith(original) &&
          response.status() === 206,
      ),
      player.play.click(),
    ]);

    expect(await ranged.request().headerValue('range')).toMatch(/^bytes=0-/);
  });

  test('plays a WebM with advancing time until it is paused', async ({
    api,
    page,
  }) => {
    const { original, player } = await open(page, api, 'webm');

    await start(player);

    const playing = await player.state();
    expect(new URL(playing.source).pathname).toContain(original);
    expect(playing.paused).toBe(false);
    await expect(player.time('0:00')).toHaveCount(0);
    await expect(player.time(duration.text)).toBeVisible();

    await player.pause.click();

    await expect(player.play).toBeVisible();
    const paused = await player.state();
    expect(paused.paused).toBe(true);
    await expect(player.time(clock(paused.current))).toBeVisible();
  });

  test('resumes playback at an unbuffered position chosen on the seek slider', async ({
    api,
    page,
  }) => {
    const release = Promise.withResolvers<void>();
    const ranges: number[] = [];
    let size = 0;
    let narrowed = false;
    await page.route(
      (url) => url.pathname.endsWith('.webm'),
      async (route) => {
        const headers = route.request().headers();
        if (!narrowed) {
          narrowed = true;
          const end = Math.floor(size / 4);
          await route.continue({
            headers: { ...headers, range: `bytes=0-${end}` },
          });
          return;
        }
        await release.promise;
        await route.continue().catch(() => {});
      },
    );
    page.on('response', (response) => {
      const range = response.headers()['content-range'];
      if (response.status() === 206 && range) {
        ranges.push(Number(range.match(/^bytes (\d+)-/)?.[1]));
      }
    });
    const opened = await open(page, api, 'webm');
    const { player } = opened;
    size = opened.size;

    await start(player);
    await expect(player.seek).toHaveAttribute('aria-valuemin', '0');
    expect(Number(await player.seek.getAttribute('aria-valuemax'))).toBeCloseTo(
      duration.seconds,
      0,
    );

    const goal = duration.seconds * limits.seek;
    await player.seek.focus();
    for (let press = 0; press < limits.presses; press++) {
      if ((await player.value(player.seek)) >= goal) break;
      await player.seek.press('ArrowRight');
    }
    const target = await player.value(player.seek);
    expect(target).toBeGreaterThanOrEqual(goal);
    expect(await player.buffers(target)).toBe(false);
    await expect(player.time(clock(target))).toBeVisible();

    release.resolve();

    await expect
      .poll(() => player.current(), { timeout: timing.play })
      .toBeGreaterThan(target + 1);
    expect((await player.state()).paused).toBe(false);
    expect(ranges.some((start) => start > size / 2)).toBe(true);
  });

  test('keeps the volume level across mute and unmute', async ({
    api,
    page,
  }) => {
    const { player } = await open(page, api, 'webm');

    await start(player);
    await player.volume.focus();
    for (let press = 0; press < limits.presses; press++) {
      if ((await player.state()).volume <= limits.volume) break;
      await player.volume.press('ArrowLeft');
    }
    const { volume: level } = await player.state();
    expect(level).toBeGreaterThan(0);
    expect(level).toBeLessThanOrEqual(limits.volume);

    await player.mute.click();

    await expect(player.unmute).toBeVisible();
    const muted = await player.state();
    expect(muted.muted || muted.volume === 0).toBe(true);

    await player.unmute.click();

    await expect(player.mute).toBeVisible();
    const unmuted = await player.state();
    expect(unmuted.muted).toBe(false);
    expect(unmuted.volume).toBeCloseTo(level);
  });

  test('enters fullscreen and returns to its place on the page', async ({
    api,
    page,
  }) => {
    const { player } = await open(page, api, 'webm');
    const filled = () =>
      player.video.evaluate((video) =>
        Boolean(document.fullscreenElement?.contains(video)),
      );
    const left = () => page.evaluate(() => document.fullscreenElement === null);

    await start(player);
    await player.pause.click();
    const before = await player.video.boundingBox();

    await player.enter.click();

    await expect.poll(filled).toBe(true);
    await expect(player.exit).toBeVisible();
    expect(
      await player.exit.evaluate((button) =>
        Boolean(document.fullscreenElement?.contains(button)),
      ),
    ).toBe(true);

    await player.exit.click();

    await expect.poll(left).toBe(true);
    await expect(player.enter).toBeVisible();
    await expect.poll(() => player.video.boundingBox()).toEqual(before);

    await player.enter.click();
    await expect.poll(filled).toBe(true);
    await page.evaluate(() => document.exitFullscreen());

    await expect(player.enter).toBeVisible();
  });

  test('plays a MOV although the browser does not name its type', async ({
    api,
    page,
  }) => {
    const { original, player } = await open(page, api, 'mov');
    expect(await named(page, 'video/quicktime')).toBe('');

    await start(player);

    expect(new URL((await player.state()).source).pathname).toContain(original);
    await expect(player.seek).toBeVisible();
    await expect(player.download).toHaveCount(0);
  });

  test('plays an MKV', async ({ api, page }) => {
    const { original, player } = await open(page, api, 'mkv');

    await start(player);

    expect(new URL((await player.state()).source).pathname).toContain(original);
    await expect(player.seek).toBeVisible();
    await expect(player.download).toHaveCount(0);
  });

  test('offers the original of a video when playing it raises an error', async ({
    api,
    page,
  }) => {
    const { original, player } = await open(page, api, 'mp4');
    expect(await named(page, 'video/mp4; codecs="hvc1"')).toBe('');

    await player.play.click();

    await expect(player.download).toBeVisible();
    await expect(player.poster).toBeVisible();
    await expect(player.play).toHaveCount(0);
    await expect(player.seek).toHaveCount(0);

    const href = (await player.download.getAttribute('href')) ?? '';
    expect(href).toContain(original);
    const [file] = await Promise.all([
      page.waitForEvent('download'),
      player.download.click(),
    ]);
    const served = await page.request.get(href);

    expect(file.suggestedFilename()).toMatch(/\.mp4$/);
    expect(served.headers()['content-type']).toMatch(/^video\//);
    expect(fs.readFileSync(await file.path())).toEqual(await served.body());
  });

  for (const { place, visit } of [
    {
      place: 'its media page',
      visit: async (_: ApiClient, id: string) => `/info/${id}`,
    },
    {
      place: 'its public page',
      visit: async (api: ApiClient, id: string) =>
        new URL((await api.shares.publishMediaShare(id)).shareUrl).pathname,
    },
  ]) {
    test(`says that a video deleted after ${place} was opened is no longer available`, async ({
      api,
      page,
    }) => {
      const { id, player } = await open(page, api, 'webm');
      await page.goto(await visit(api, id));
      await live(page);
      await expect(player.play).toBeVisible();

      await api.content.deleteMedia(id);
      await player.play.click();

      await expect(player.gone).toBeVisible();
      await expect(player.video).toHaveCount(0);
      await expect(player.play.or(player.pause)).toHaveCount(0);
      await expect(player.seek).toHaveCount(0);
      await expect(player.download).toHaveCount(0);
    });
  }

  test('says that a video deleted while it was played is no longer available', async ({
    api,
    page,
  }) => {
    const { promise: deleted, resolve } = Promise.withResolvers<void>();
    let narrowed = false;
    await page.route(
      (url) => url.pathname.endsWith('.webm'),
      async (route) => {
        if (narrowed) {
          await deleted;
          await route.continue();
          return;
        }
        narrowed = true;
        await route.continue({
          headers: { ...route.request().headers(), range: 'bytes=0-262143' },
        });
      },
    );
    const { id, player } = await open(page, api, 'webm');

    await start(player);
    await api.content.deleteMedia(id);
    await player.seek.press('End');
    resolve();
    await player.play.click();

    await expect(player.gone).toBeVisible();
    await expect(player.download).toHaveCount(0);
  });
});
