import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import type { ApiClient } from '@e2e/helpers/api';
import { gate } from '@e2e/helpers/gate';
import { address, lose, waiting } from '@e2e/helpers/poster';
import { provisionUser } from '@e2e/helpers/provisioning';
import { sample } from '@e2e/helpers/sample';
import { paused } from '@e2e/helpers/scheduler';
import { live } from '@e2e/helpers/ssr';
import { HistoryPage } from '@e2e/pages/HistoryPage';
import type { Page } from '@playwright/test';
import { randomBytes } from 'crypto';

const videos = {
  frameless: 'frameless.mp4',
  short: 'sample.webm',
} as const;

const timing = { hour: 3_600_000, retry: 200 } as const;

function requests(page: Page, id: string, matches = address(id)) {
  const seen: string[] = [];
  page.on('request', (request) => {
    if (matches(new URL(request.url()))) {
      seen.push(request.url());
    }
  });

  return () => seen.length;
}

function topics(url: URL) {
  if (url.pathname !== '/sse') return [];
  return url.searchParams
    .getAll('topic')
    .filter((topic) => topic.startsWith('posters/'));
}

function streams(page: Page) {
  const seen: string[][] = [];
  page.on('request', (request) => {
    const requested = topics(new URL(request.url()));
    if (requested.length) seen.push(requested.sort());
  });

  return () => seen;
}

const stream = (url: URL) => topics(url).length > 0;

function connected(page: Page) {
  return page.waitForResponse((response) => stream(new URL(response.url())));
}

function drop(page: Page) {
  return page.route(
    stream,
    (route) =>
      route.fulfill({
        contentType: 'text/event-stream',
        body: `retry: ${timing.retry}\n\n`,
      }),
    { times: 1 },
  );
}

function show(page: Page, state: DocumentVisibilityState) {
  return page.evaluate((state) => {
    Object.defineProperties(document, {
      visibilityState: { configurable: true, value: state },
      hidden: { configurable: true, value: state === 'hidden' },
    });
    document.dispatchEvent(new Event('visibilitychange'));
  }, state);
}

function frameless(api: ApiClient, isPublic = false) {
  const token = randomBytes(8);
  const video = sample(videos.frameless);
  token.copy(video, video.length - token.length);

  return api.content.uploadImage({
    isPublic,
    file: new Blob([Uint8Array.from(video)], { type: 'video/mp4' }),
    fileName: `${unique('frameless').username}.mp4`,
  });
}

test.describe(
  'Poster of a tile on screen',
  { tag: ['@serial', '@sc-2348'] },
  () => {
    test('is never asked for while it is missing, after an hour or a dropped connection', async ({
      signIn,
    }) => {
      const account = unique('missing');
      const owner = await provisionUser(account);
      const ready = await owner.content.uploadVideo(videos.short);
      await paused(async () => {
        const pending = await frameless(owner);
        const page = await signIn(account);
        const historyPage = new HistoryPage(page);
        await lose(page, ready);
        const missing = requests(page, pending);
        const failed = requests(page, ready);
        const opened = streams(page);
        await drop(page);
        const restored = page.waitForResponse(
          (response) =>
            stream(new URL(response.url())) && opened().length === 2,
        );

        await page.clock.install();
        await historyPage.useGridView();
        await page.goto(HistoryPage.URL);
        await live(page);
        await restored;
        const tile = historyPage.cardFor(ready);
        await expect(tile.getByText('Image unavailable')).toBeVisible();
        const before = failed();
        expect(before).toBeGreaterThan(0);

        await page.clock.fastForward(timing.hour);
        await expect(waiting(historyPage.cardFor(pending))).toBeVisible();

        expect(missing()).toBe(0);
        expect(failed()).toBe(before);
        const requested = [`posters/${pending}`];
        expect(opened()).toEqual([requested, requested]);
      });
    });

    test('shares one connection with every other missing poster', async ({
      signIn,
    }) => {
      const account = unique('several');
      const owner = await provisionUser(account);
      await paused(async () => {
        const ids = [
          await frameless(owner),
          await frameless(owner),
          await frameless(owner),
        ];
        const page = await signIn(account);
        const historyPage = new HistoryPage(page);
        const asked = ids.map((id) => requests(page, id));
        const opened = streams(page);

        await historyPage.useGridView();
        const connection = connected(page);
        await page.goto(HistoryPage.URL);
        await live(page);
        await connection;
        await expect(waiting(page.getByRole('main'))).toHaveCount(ids.length);

        expect(asked.map((count) => count())).toEqual(ids.map(() => 0));
        expect(opened()).toEqual([ids.map((id) => `posters/${id}`).sort()]);
      });
    });
  },
);

test.describe(
  'Poster that becomes ready behind a tile on screen',
  { tag: ['@serial', '@sc-2348'] },
  () => {
    async function expectPoster(historyPage: HistoryPage, id: string) {
      const tile = historyPage.cardFor(id);
      const poster = tile.locator(`img[src*="${id}"]`).first();
      await expect(poster).toBeVisible();
      await expect(poster).not.toHaveJSProperty('naturalWidth', 0);
      await expect(waiting(tile)).toHaveCount(0);
    }

    test('replaces the placeholder in History without a reload', async ({
      api,
      page,
      historyPage,
    }) => {
      const loads: string[] = [];
      await historyPage.useGridView();

      const id = await paused(async () => {
        const id = await api.content.uploadVideo(videos.short, {
          pending: true,
        });
        const connection = connected(page);
        await page.goto(HistoryPage.URL);
        await live(page);
        await connection;
        await expect(waiting(historyPage.cardFor(id))).toBeVisible();
        page.on('load', () => loads.push(page.url()));

        return id;
      });

      await api.content.awaitPoster(id);

      await expectPoster(historyPage, id);
      expect(loads).toEqual([]);
    });

    test('waits without a connection while the page is hidden', async ({
      api,
      page,
      historyPage,
    }) => {
      const opened = streams(page);
      await historyPage.useGridView();

      const id = await paused(async () => {
        const id = await api.content.uploadVideo(videos.short, {
          pending: true,
        });
        const connection = connected(page);
        await page.goto(HistoryPage.URL);
        await live(page);
        await connection;
        const closed = page.waitForEvent('requestfailed', (request) =>
          stream(new URL(request.url())),
        );
        await show(page, 'hidden');
        await closed;

        return id;
      });

      await api.content.awaitPoster(id);
      await expect(waiting(historyPage.cardFor(id))).toBeVisible();
      expect(opened()).toHaveLength(1);

      await show(page, 'visible');

      await expectPoster(historyPage, id);
      expect(opened()).toHaveLength(2);
    });

    test('arrives when the page is shown again after a refused connection', async ({
      api,
      page,
      historyPage,
    }) => {
      const opened = streams(page);
      await historyPage.useGridView();
      await page.route(stream, (route) => route.fulfill({ status: 502 }), {
        times: 1,
      });

      const id = await paused(async () => {
        const id = await api.content.uploadVideo(videos.short, {
          pending: true,
        });
        const refused = connected(page);
        await page.goto(HistoryPage.URL);
        await live(page);
        expect((await refused).status()).toBe(502);

        return id;
      });

      await api.content.awaitPoster(id);
      await expect(waiting(historyPage.cardFor(id))).toBeVisible();
      expect(opened()).toHaveLength(1);

      await show(page, 'visible');

      await expectPoster(historyPage, id);
      expect(opened()).toHaveLength(2);
    });

    for (const { moment, prepare } of [
      { moment: 'before the connection stood', prepare: async () => {} },
      { moment: 'while the connection was down', prepare: drop },
    ]) {
      test(`arrives when it was finished ${moment}`, async ({
        api,
        page,
        historyPage,
      }) => {
        const loads: string[] = [];
        await historyPage.useGridView();
        const { started, release } = await gate(page, stream);
        await prepare(page);

        const id = await paused(async () => {
          const id = await api.content.uploadVideo(videos.short, {
            pending: true,
          });
          await page.goto(HistoryPage.URL);
          await live(page);
          await started;
          page.on('load', () => loads.push(page.url()));

          return id;
        });
        const asked = requests(page, id);

        await api.content.awaitPoster(id);
        await expect(waiting(historyPage.cardFor(id))).toBeVisible();
        expect(asked()).toBe(0);
        release();

        await expectPoster(historyPage, id);
        expect(loads).toEqual([]);
      });
    }
  },
);
