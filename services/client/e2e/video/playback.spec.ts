import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { live } from '@e2e/helpers/ssr';
import { ImageInfoPage } from '@e2e/pages/ImageInfoPage';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';

const clips = { webm: 'player.webm', voiced: 'voiced.mp4' } as const;

const timing = { play: 15000, failure: 60000 } as const;
const screens = [
  { name: 'a 16:9', width: 1280, height: 720 },
  { name: 'an ultrawide', width: 1680, height: 720 },
  { name: 'a landscape phone', width: 844, height: 390 },
] as const;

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

  test('enters the fullscreen of the video where a page has none of its own', async ({
    signIn,
  }) => {
    const account = unique('native');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadSample(clips.webm);
    const page = await signIn(account);
    const player = new VideoPlayer(page, id);
    const info = new ImageInfoPage(page);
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
