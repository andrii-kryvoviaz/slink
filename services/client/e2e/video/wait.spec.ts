import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import type { ApiClient } from '@e2e/helpers/api';
import { items } from '@e2e/helpers/explore';
import { gate } from '@e2e/helpers/gate';
import { address, lose, waiting } from '@e2e/helpers/poster';
import { provisionUser } from '@e2e/helpers/provisioning';
import { sample } from '@e2e/helpers/sample';
import { paused } from '@e2e/helpers/scheduler';
import { live } from '@e2e/helpers/ssr';
import { ExplorePage } from '@e2e/pages/ExplorePage';
import { HistoryPage } from '@e2e/pages/HistoryPage';
import { NotificationsPage } from '@e2e/pages/NotificationsPage';
import { SharesPage } from '@e2e/pages/SharesPage';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';
import type { Page } from '@playwright/test';
import { randomBytes, randomUUID } from 'crypto';

const videos = {
  frameless: 'frameless.mp4',
  short: 'sample.webm',
} as const;

const limits = { topics: 100 } as const;
const timing = { hour: 3_600_000, retry: 200 } as const;

const original = (id: string) => (url: URL) =>
  url.pathname.includes(id) && /\.(mp4|webm)$/.test(url.pathname);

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

async function shared(api: ApiClient, id: string) {
  const share = await api.shares.publishMediaShare(id);

  return new URL(share.shareUrl).pathname;
}

function thumbnails(page: Page, id: string) {
  const shares = new SharesPage(page);
  const notifications = new NotificationsPage(page);
  const row = shares.rowForMedia(id);
  const entry = notifications.entryByText(/commented/);

  return [
    {
      name: 'My Shares',
      url: SharesPage.URL,
      placeholder: shares.thumbnailIcon(row),
      picture: shares.thumbnail(row),
    },
    {
      name: 'notifications',
      url: NotificationsPage.URL,
      placeholder: notifications.thumbnailSkeleton(entry),
      picture: notifications.thumbnail(entry),
    },
  ];
}

async function noticed(api: ApiClient, id: string) {
  await shared(api, id);
  const reader = await provisionUser(unique('reader'));
  await reader.content.createComment(id, 'A comment');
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
        await expect(tile.getByText('Media unavailable')).toBeVisible();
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
  'Poster of a small thumbnail',
  { tag: ['@serial', '@sc-2348'] },
  () => {
    test('is never asked for in My Shares and notifications while it is missing', async ({
      signIn,
    }) => {
      const account = unique('listed');
      const owner = await provisionUser(account);
      await paused(async () => {
        const id = await frameless(owner, true);
        await noticed(owner, id);
        const page = await signIn(account);
        await page.clock.install();

        for (const { name, url, placeholder, picture } of thumbnails(
          page,
          id,
        )) {
          await test.step(name, async () => {
            const asked = requests(page, id);
            const connection = connected(page);
            await page.goto(url);
            await live(page);
            await connection;
            await expect(placeholder).toBeVisible();

            await page.clock.fastForward(timing.hour);
            await expect(placeholder).toBeVisible();
            await expect(picture).toHaveCount(0);

            expect(asked()).toBe(0);
          });
        }
      });
    });
  },
);

test.describe(
  'Poster that becomes ready behind a small thumbnail',
  { tag: ['@serial', '@sc-2348'] },
  () => {
    test('replaces the placeholder in My Shares and notifications without a reload', async ({
      signIn,
    }) => {
      const account = unique('small');
      const owner = await provisionUser(account);
      const pages = [await signIn(account), await signIn(account)];
      const loads: string[] = [];

      const id = await paused(async () => {
        const id = await owner.content.uploadVideo(videos.short, {
          isPublic: true,
          pending: true,
        });
        await noticed(owner, id);

        for (const [index, page] of pages.entries()) {
          const { url, placeholder } = thumbnails(page, id)[index];
          const connection = connected(page);
          await page.goto(url);
          await live(page);
          await connection;
          await expect(placeholder).toBeVisible();
          page.on('load', () => loads.push(page.url()));
        }

        return id;
      });

      await owner.content.awaitPoster(id);

      for (const [index, page] of pages.entries()) {
        const { placeholder, picture } = thumbnails(page, id)[index];
        await expect(picture).toBeVisible();
        await expect(picture).not.toHaveJSProperty('naturalWidth', 0);
        await expect(placeholder).toHaveCount(0);
      }
      expect(loads).toEqual([]);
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

    test('makes room for the next one when more are missing than one connection takes', async ({
      signIn,
    }) => {
      const account = unique('crowd');
      const owner = await provisionUser(account);
      const { displayName } = (await owner.users.getMe()).data;
      const page = await signIn(account);
      const explore = new ExplorePage(page);
      const opened = streams(page);
      const others = Array.from({ length: limits.topics }, () => randomUUID());
      await page.route(
        (url) =>
          url.pathname === items &&
          url.searchParams.get('searchTerm') === displayName,
        async (route) => {
          const response = await route.fetch();
          const { data, meta } = await response.json();
          expect(data).toHaveLength(1);
          const crowd = others.map((id) => {
            const [row] = structuredClone(data);
            row.resource.id = id;
            return row;
          });
          await route.fulfill({
            response,
            json: { data: [...data, ...crowd], meta },
          });
        },
      );

      const id = await paused(async () => {
        const id = await owner.content.uploadVideo(videos.short, {
          isPublic: true,
          pending: true,
        });
        await page.goto(
          `${ExplorePage.URL}?search=${unique('nobody').username}&searchBy=user`,
        );
        await live(page);
        const connection = connected(page);
        await explore.search(displayName);

        expect((await connection).status()).toBe(200);
        await expect(waiting(page.getByRole('main'))).toHaveCount(
          limits.topics + 1,
        );
        expect(opened()).toHaveLength(1);
        expect(opened()[0]).toHaveLength(limits.topics);
        expect(opened()[0]).toContain(`posters/${id}`);

        return id;
      });

      await owner.content.awaitPoster(id);

      await expect(waiting(page.getByRole('main'))).toHaveCount(limits.topics);
      await expect
        .poll(() => opened().at(-1))
        .toEqual(others.map((other) => `posters/${other}`).sort());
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

test.describe('Poster in the player', { tag: '@sc-2348' }, () => {
  test(
    'is never asked for while it is missing, however much time passes',
    { tag: '@serial' },
    async ({ browser, signIn }) => {
      const account = unique('player');
      const owner = await provisionUser(account);
      const { displayName } = (await owner.users.getMe()).data;
      await paused(async () => {
        const id = await frameless(owner, true);
        const link = await shared(owner, id);
        const owned = await signIn(account);
        await using context = await browser.newContext({
          storageState: undefined,
        });
        const guest = await context.newPage();
        const explore = new ExplorePage(owned);
        const played = [owned, guest].map((page) =>
          requests(page, id, original(id)),
        );
        await owned.clock.install();
        await guest.clock.install();

        for (const { name, page, url, scope } of [
          {
            name: 'media page',
            page: owned,
            url: `/info/${id}`,
            scope: owned.getByRole('main'),
          },
          {
            name: 'public page',
            page: guest,
            url: link,
            scope: guest.getByRole('main'),
          },
          {
            name: 'post viewer',
            page: owned,
            url: `${ExplorePage.URL}?search=${displayName}&searchBy=user&post=${id}`,
            scope: explore.viewer,
          },
        ]) {
          await test.step(name, async () => {
            const asked = requests(page, id);
            const connection = connected(page);
            await page.goto(url);
            await live(page);
            await connection;
            const placeholder = waiting(scope);
            await expect(placeholder).toBeVisible();

            await page.clock.fastForward(timing.hour);
            await expect(placeholder).toBeVisible();

            expect(asked()).toBe(0);
          });
        }

        await test.step('closed post viewer', async () => {
          const asked = requests(owned, id);
          await explore.closeViewer();
          await owned.clock.fastForward(timing.hour);
          await expect(waiting(owned.getByRole('main'))).toBeVisible();
          expect(asked()).toBe(0);
        });

        expect(played.map((count) => count())).toEqual([0, 0]);
        expect((await owner.content.getMedia(id)).views).toBe(0);

        const { href } = new URL(`/media/${id}.mp4`, guest.url());
        expect((await guest.request.get(href)).ok()).toBe(true);
        expect((await owner.content.getMedia(id)).views).toBe(1);
      });
    },
  );

  test('is not asked for again once it is there', async ({ signIn }) => {
    const account = unique('posted');
    const owner = await provisionUser(account);
    const id = await owner.content.uploadVideo(videos.short);
    const link = await shared(owner, id);
    const page = await signIn(account);
    const player = new VideoPlayer(page, id);
    const asked = requests(page, id);
    const opened = streams(page);
    await page.clock.install();

    for (const [url, still] of [
      [`/info/${id}`, player.preview],
      [link, player.poster],
    ] as const) {
      await test.step(url, async () => {
        await page.goto(url);
        await live(page);
        await expect(still).toBeVisible();
        await expect(still).not.toHaveJSProperty('naturalWidth', 0);
        const before = asked();

        await page.clock.fastForward(timing.hour);
        await expect(still).toBeVisible();

        expect(asked()).toBe(before);
        expect(opened()).toEqual([]);
      });
    }
  });
});

test.describe(
  'Poster that becomes ready behind an open player',
  { tag: ['@serial', '@sc-2348'] },
  () => {
    test('replaces the placeholder on the media page and the public page without a reload', async ({
      browser,
      signIn,
    }) => {
      const account = unique('awaited');
      const owner = await provisionUser(account);
      const media = await signIn(account);
      await using context = await browser.newContext({
        storageState: undefined,
      });
      const guest = await context.newPage();
      const pages = [media, guest];
      const loads: string[] = [];
      const played: (() => number)[] = [];

      const id = await paused(async () => {
        const id = await owner.content.uploadVideo(videos.short, {
          pending: true,
        });
        const link = await shared(owner, id);

        for (const [page, url] of [
          [media, `/info/${id}`],
          [guest, link],
        ] as const) {
          played.push(requests(page, id, original(id)));
          const connection = connected(page);
          await page.goto(url);
          await live(page);
          await connection;
          await expect(waiting(page)).toBeVisible();
          page.on('load', () => loads.push(page.url()));
        }

        return id;
      });

      await owner.content.awaitPoster(id);

      for (const page of pages) {
        const { poster } = new VideoPlayer(page, id);
        await expect(poster).toBeVisible();
        await expect(poster).not.toHaveJSProperty('naturalWidth', 0);
        await expect(waiting(page)).toHaveCount(0);
      }

      await expect(new VideoPlayer(media, id).preview).toBeVisible();
      expect(loads).toEqual([]);
      expect(played.map((count) => count())).toEqual([0, 0]);
      expect((await owner.content.getMedia(id)).views).toBe(0);
    });
  },
);

test.describe(
  'Poster that never comes',
  { tag: ['@serial', '@sc-2348'] },
  () => {
    test('ends the wait in History, notifications and the player without a reload', async ({
      signIn,
    }) => {
      const account = unique('hopeless');
      const owner = await provisionUser(account);
      const tiles = await signIn(account);
      const entries = await signIn(account);
      const media = await signIn(account);
      const pages = [tiles, entries, media];
      const historyPage = new HistoryPage(tiles);
      const notifications = new NotificationsPage(entries);
      const entry = notifications.entryByText(/commented/);
      const skeleton = notifications.thumbnailSkeleton(entry);
      const loads: string[] = [];
      await historyPage.useGridView();

      const { id, asked } = await paused(async () => {
        const id = await frameless(owner, true);
        const asked = pages.map((page) => requests(page, id));
        await noticed(owner, id);

        for (const [page, url, placeholder] of [
          [tiles, HistoryPage.URL, waiting(historyPage.cardFor(id))],
          [entries, NotificationsPage.URL, skeleton],
          [media, `/info/${id}`, waiting(media.getByRole('main'))],
        ] as const) {
          const connection = connected(page);
          await page.goto(url);
          await live(page);
          await connection;
          await expect(placeholder).toBeVisible();
          page.on('load', () => loads.push(page.url()));
        }

        const { data } = await owner.content.getMediaResponse(id);
        expect(data).toMatchObject({ media: { poster: 'pending' } });

        return { id, asked };
      });

      const opened = pages.map((page) => streams(page));
      const expectSettled = async () => {
        const tile = historyPage.cardFor(id);
        await expect(waiting(tile)).toHaveCount(0);
        await expect(tile.getByText('Media unavailable')).toHaveCount(0);
        await expect(
          tile.getByRole('img', { name: 'Video', exact: true }),
        ).toBeVisible();
        await expect(
          tile.getByText('0:01', { exact: true }).first(),
        ).toBeVisible();
        await expect(notifications.thumbnailIcons(entry)).toHaveCount(2);
        await expect(skeleton).toHaveCount(0);
        await expect(new VideoPlayer(media, id).play).toBeVisible();
        await expect(waiting(media)).toHaveCount(0);
        await expect(media.locator(`img[src*="${id}"]`)).toHaveCount(0);
      };

      await expectSettled();
      expect(loads).toEqual([]);
      const { data } = await owner.content.getMediaResponse(id);
      expect(data).toMatchObject({ media: { poster: 'none' } });

      for (const page of pages) {
        await page.reload();
        await live(page);
      }
      await expectSettled();

      expect(asked.map((count) => count())).toEqual([0, 0, 0]);
      expect(opened.map((list) => list())).toEqual([[], [], []]);
    });
  },
);
