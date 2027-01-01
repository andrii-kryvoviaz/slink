import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { live } from '@e2e/helpers/ssr';
import { MediaInfoPage } from '@e2e/pages/MediaInfoPage';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';
import type { Browser } from '@playwright/test';

const clips = { webm: 'player.webm', voiced: 'voiced.mp4' } as const;

const timing = { play: 15000, failure: 60000 } as const;
const limits = { presses: 5 } as const;
const screens = [
  { name: 'a 16:9', width: 1280, height: 720 },
  { name: 'an ultrawide', width: 1680, height: 720 },
  { name: 'a landscape phone', width: 844, height: 390 },
] as const;

type Clip = keyof typeof clips;

async function visit(browser: Browser, clip: Clip) {
  const owner = await provisionUser(unique('visited'));
  const id = await owner.content.uploadSample(clips[clip]);
  const { shareUrl } = await owner.shares.publishMediaShare(id);
  const context = await browser.newContext({ storageState: undefined });
  const page = await context.newPage();
  const counts = { GET: 0, HEAD: 0 };
  let failures = 0;
  let release = Promise.resolve();
  let online = true;
  let busy: number | undefined;

  await page.route(
    (url) => /\.(webm|mp4)$/.test(url.pathname) && url.pathname.includes(id),
    async (route) => {
      const method = route.request().method() as keyof typeof counts;
      counts[method] += 1;
      if (!online) {
        await route.abort('connectionfailed');
        return;
      }
      if (busy) {
        await route.fulfill({ status: busy });
        return;
      }
      if (method === 'GET' && failures > 0) {
        failures -= 1;
        await release;
        await route.fulfill({ status: 503 });
        return;
      }
      await route.continue();
    },
  );
  await page.goto(new URL(shareUrl).pathname);
  await live(page);

  return {
    [Symbol.asyncDispose]: () => context.close(),
    player: new VideoPlayer(page, id),
    counts,
    views: async () => (await owner.content.getMedia(id)).views,
    fail: (requests: number, after = Promise.resolve()) => {
      failures = requests;
      release = after;
    },
    connect: (state: boolean) => {
      online = state;
    },
    answer: (status?: number) => {
      busy = status;
    },
  };
}

test.describe('Video whose first request fails', () => {
  test('is loaded once more and plays on from the chosen position', async ({
    browser,
  }) => {
    test.setTimeout(timing.failure);
    await using visitor = await visit(browser, 'webm');
    const { player, counts } = visitor;

    visitor.connect(false);
    await player.play.click();
    await expect.poll(() => counts.HEAD, { timeout: timing.play }).toBe(1);
    await expect(player.play).toBeVisible();
    for (let press = 0; press < limits.presses; press++) {
      await player.seek.press('ArrowRight');
    }
    const target = await player.value(player.seek);
    expect(target).toBe(limits.presses);

    visitor.connect(true);
    visitor.fail(1);
    await player.play.click();

    await expect
      .poll(() => player.current(), { timeout: timing.play })
      .toBeGreaterThan(target + 1);
    await expect(player.pause).toBeVisible();
    await expect(player.download).toHaveCount(0);
    expect(counts.HEAD).toBe(2);
    expect(await visitor.views()).toBe(1);
  });

  test('offers the original once the second request fails too', async ({
    browser,
  }) => {
    await using visitor = await visit(browser, 'webm');
    const { player, counts } = visitor;

    visitor.fail(Infinity);
    await player.play.click();

    await expect(player.download).toBeVisible();
    await expect(player.video).toHaveCount(0);
    expect(counts.GET).toBe(2);
    expect(await visitor.views()).toBe(0);
  });

  for (const status of [408, 429, 503]) {
    test(`plays on the next press after the server answered ${status}`, async ({
      browser,
    }) => {
      await using visitor = await visit(browser, 'webm');
      const { player, counts } = visitor;

      visitor.answer(status);
      await player.play.click();

      await expect.poll(() => counts.HEAD).toBe(1);
      await expect(player.play).toBeVisible();
      await expect(player.gone).toHaveCount(0);
      await expect(player.download).toHaveCount(0);

      visitor.answer();
      await player.play.click();

      await expect
        .poll(() => player.current(), { timeout: timing.play })
        .toBeGreaterThan(1);
    });
  }

  test('stays paused when it was paused before the request failed', async ({
    browser,
  }) => {
    await using visitor = await visit(browser, 'webm');
    const { player, counts } = visitor;
    const { promise, resolve } = Promise.withResolvers<void>();

    visitor.fail(1, promise);
    await player.play.click();
    await expect.poll(() => counts.GET).toBe(1);
    await player.pause.click();
    resolve();
    await expect(player.video).not.toHaveJSProperty('error', null);
    await expect(player.play).toBeVisible();

    await player.play.click();

    await expect
      .poll(() => player.current(), { timeout: timing.play })
      .toBeGreaterThan(1);
    await expect(player.download).toHaveCount(0);
    expect(counts.HEAD).toBe(0);
  });
});

test.describe('Video playback on the media page', { tag: '@sc-1693' }, () => {
  test('keeps every control on the screen in fullscreen', async ({
    signIn,
  }) => {
    const account = unique('fullscreen');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadSample(clips.webm);
    const page = await signIn(account);
    const player = new VideoPlayer(page, id);

    for (const { name, width, height } of screens) {
      await test.step(name, async () => {
        await page.setViewportSize({ width, height });
        await page.goto(`/info/${id}`);
        await live(page);
        await player.play.click();
        await player.pause.click();
        await player.enter.click();
        await expect(player.exit).toBeVisible();

        for (const control of [
          player.video,
          player.play,
          player.seek,
          player.mute,
          player.volume,
          player.exit,
        ]) {
          await expect(control).toBeInViewport({ ratio: 1 });
        }

        await player.exit.click();
        await expect(player.enter).toBeVisible();
      });
    }
  });

  test('plays on from the same position after the connection was lost', async ({
    signIn,
  }) => {
    test.setTimeout(timing.failure * 2);
    const account = unique('connection');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadSample(clips.webm);
    const page = await signIn(account);
    const player = new VideoPlayer(page, id);
    let served = 0;
    let online = false;
    await page.route(
      (url) => url.pathname.endsWith(`${id}.webm`),
      async (route) => {
        served += 1;
        if (served === 1) {
          await route.continue({
            headers: { ...route.request().headers(), range: 'bytes=0-262143' },
          });
          return;
        }
        if (!online) {
          await route.abort('connectionfailed');
          return;
        }
        await route.continue();
      },
    );

    await page.goto(`/info/${id}`);
    await live(page);
    await player.play.click();
    await expect
      .poll(() => player.current(), { timeout: timing.play })
      .toBeGreaterThan(1);
    await player.seek.press('End');
    for (let press = 0; press < 20; press++) {
      await player.seek.press('ArrowLeft');
    }
    const target = await player.value(player.seek);

    await expect(player.play.or(player.download)).toBeVisible({
      timeout: timing.failure,
    });
    await expect(player.download).toHaveCount(0);
    expect(await player.value(player.seek)).toBe(target);

    const failed = served;
    await player.play.click();
    await expect.poll(() => served).toBeGreaterThan(failed);
    await expect(player.play).toBeVisible({ timeout: timing.failure });
    await expect(player.download).toHaveCount(0);
    expect(await player.value(player.seek)).toBe(target);

    online = true;
    await player.play.click();
    await expect
      .poll(() => player.current(), { timeout: timing.play })
      .toBeGreaterThan(target + 1);
    await expect(player.pause).toBeVisible();
  });

  test('plays after the connection was lost before the video was read', async ({
    signIn,
  }) => {
    test.setTimeout(timing.failure * 3);
    const account = unique('unread');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadSample(clips.webm);
    const page = await signIn(account);
    const player = new VideoPlayer(page, id);
    const methods: string[] = [];
    let online = false;
    await page.route(
      (url) => url.pathname.endsWith(`${id}.webm`),
      async (route) => {
        methods.push(route.request().method());
        if (!online) {
          await route.abort('connectionfailed');
          return;
        }
        await route.continue();
      },
    );
    const lost = async (attempts: number) => {
      await expect
        .poll(() => methods.filter((method) => method === 'HEAD').length, {
          timeout: timing.failure,
        })
        .toBe(attempts);
      await expect(player.play).toBeVisible();
      await expect(player.download).toHaveCount(0);
    };

    await page.goto(`/info/${id}`);
    await live(page);
    await player.play.click();
    await lost(1);
    await player.play.click();
    await lost(2);

    online = true;
    await player.play.click();

    await expect
      .poll(() => player.current(), { timeout: timing.play })
      .toBeGreaterThan(1);
    await expect(player.pause).toBeVisible();
    await expect(player.download).toHaveCount(0);
  });

  test('offers the original when only the sound of a video can be decoded', async ({
    signIn,
  }) => {
    const account = unique('voiced');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadSample(clips.voiced);
    await owner.content.awaitPoster(id);
    const page = await signIn(account);
    const player = new VideoPlayer(page, id);
    const errors: Error[] = [];
    page.on('pageerror', (error) => errors.push(error));

    await page.goto(`/info/${id}`);
    await live(page);
    expect(
      await page.evaluate(() =>
        document.createElement('video').canPlayType('video/mp4; codecs="hvc1"'),
      ),
    ).toBe('');
    await player.play.click();

    await expect(player.download).toBeVisible();
    await expect(player.poster).toBeVisible();
    await expect(player.video).toHaveCount(0);
    await expect(player.play.or(player.pause)).toHaveCount(0);
    await expect(player.seek).toHaveCount(0);
    expect(errors).toEqual([]);
  });

  test('has no fullscreen button in a frame that may not enter fullscreen', async ({
    signIn,
  }) => {
    const account = unique('framed');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadSample(clips.webm);
    const share = await owner.shares.publishMediaShare(id);
    const page = await signIn(account);
    const errors: Error[] = [];
    page.on('pageerror', (error) => errors.push(error));

    await page.goto(new URL(share.shareUrl).pathname);
    await page.evaluate(() => {
      const frame = document.createElement('iframe');
      frame.allow = "fullscreen 'none'";
      frame.src = location.href;
      frame.width = '800';
      frame.height = '600';
      document.body.replaceChildren(frame);
    });
    const frame = page.frameLocator('iframe');
    const button = (name: string) =>
      frame.getByRole('button', { name, exact: true });

    await expect(frame.locator('html')).toHaveAttribute('data-ready', '', {
      timeout: timing.play,
    });
    await button('Play').click();
    await expect
      .poll(
        () =>
          frame
            .locator('video')
            .evaluate((video: HTMLVideoElement) => video.currentTime),
        { timeout: timing.play },
      )
      .toBeGreaterThan(0);

    expect(
      await frame.locator('video').evaluate(() => document.fullscreenEnabled),
    ).toBe(false);
    await expect(button('Mute')).toBeVisible();
    await expect(button('Enter fullscreen')).toHaveCount(0);
    expect(errors).toEqual([]);
  });

  test('enters the fullscreen of the video where a page has none of its own', async ({
    signIn,
  }) => {
    const account = unique('native');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadSample(clips.webm);
    const page = await signIn(account);
    const player = new VideoPlayer(page, id);
    const info = new MediaInfoPage(page);
    const description = `Described ${Date.now()}`;
    const errors: Error[] = [];
    page.on('pageerror', (error) => errors.push(error));
    await page.addInitScript(() => {
      Object.defineProperty(Document.prototype, 'fullscreenEnabled', {
        get: () => false,
      });
      Object.defineProperties(HTMLVideoElement.prototype, {
        webkitSupportsFullscreen: {
          get(this: HTMLVideoElement) {
            return this.readyState > 0 && this.dataset.native === undefined;
          },
        },
        webkitEnterFullscreen: {
          value(
            this: HTMLVideoElement & { webkitSupportsFullscreen: boolean },
          ) {
            if (!this.webkitSupportsFullscreen) {
              throw new DOMException('Refused', 'InvalidStateError');
            }
            this.dataset.native = 'entered';
          },
        },
      });
    });

    await page.goto(`/info/${id}`);
    await live(page);
    await player.play.click();
    await expect(player.enter).toBeVisible();

    const [saved] = await Promise.all([
      page.waitForResponse(
        (response) =>
          response.request().method() === 'PATCH' &&
          new URL(response.url()).pathname.endsWith(id),
      ),
      info.saveDescription(description),
    ]);
    expect(saved.ok()).toBe(true);
    await expect(
      page.getByRole('button', { name: description, exact: true }),
    ).toBeVisible();
    await player.enter.click();
    await expect(player.video).toHaveAttribute('data-native', 'entered');

    await player.enter.click();
    await expect(player.enter).toBeVisible();
    expect(errors).toEqual([]);
  });

  test('stays as it is when the browser refuses to enter or leave fullscreen', async ({
    signIn,
  }) => {
    const account = unique('refused');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadSample(clips.webm);
    const page = await signIn(account);
    const player = new VideoPlayer(page, id);
    const errors: Error[] = [];
    page.on('pageerror', (error) => errors.push(error));
    await page.addInitScript(() => {
      const refuse = () => Promise.reject(new TypeError('Refused'));
      const { requestFullscreen } = Element.prototype;
      Element.prototype.requestFullscreen = () => {
        Element.prototype.requestFullscreen = requestFullscreen;
        return refuse();
      };
      Document.prototype.exitFullscreen = refuse;
    });

    await page.goto(`/info/${id}`);
    await live(page);
    await player.play.click();

    await player.enter.click();
    await expect(player.enter).toBeVisible();
    await expect(player.exit).toHaveCount(0);

    await player.enter.click();
    await expect(player.exit).toBeVisible();
    await player.exit.click();
    await expect(player.exit).toBeVisible();

    expect(errors).toEqual([]);
  });

  test('has no volume slider where a page cannot set the volume', async ({
    signIn,
  }) => {
    const account = unique('volume');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadSample(clips.webm);
    const page = await signIn(account);
    const player = new VideoPlayer(page, id);
    await page.addInitScript(() => {
      Object.defineProperty(HTMLMediaElement.prototype, 'volume', {
        get: () => 1,
        set: () => {},
      });
    });

    await page.goto(`/info/${id}`);
    await live(page);
    await player.play.click();

    await expect(player.mute).toBeVisible();
    await expect(player.volume).toHaveCount(0);
    await player.mute.click();
    await expect(player.unmute).toBeVisible();
  });
});
