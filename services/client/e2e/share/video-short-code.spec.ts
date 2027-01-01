import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { ApiClient } from '@e2e/helpers/api';
import { bytes } from '@e2e/helpers/format';
import { resolveBaseURL } from '@e2e/helpers/session';
import { live } from '@e2e/helpers/ssr';
import { answer, visitors } from '@e2e/helpers/visitors';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';
import type { Page } from '@playwright/test';
import { randomBytes } from 'crypto';

const password = 'SharePass123!';
const timing = { play: 15000, expiry: 3000, expired: 15000 } as const;

const fixture = 'shared.webm';
const video = {
  extension: 'webm',
  type: 'video/webm',
  width: '160',
  height: '120',
  seconds: '4',
} as const;

type Options = { isPublic?: boolean; description?: string };

async function upload(
  api: ApiClient,
  { isPublic = false, description = '' }: Options = {},
) {
  const id = await api.content.uploadVideo(fixture, { isPublic });
  if (description) await api.content.updateMedia(id, { description });

  return {
    id,
    description,
    name: `${id}.${video.extension}`,
    original: `/media/${id}.${video.extension}`,
    poster: `/media/${id}.webp`,
  };
}

async function link(api: ApiClient, id: string) {
  const share = await api.shares.publishMediaShare(id);
  const code = api.shares.getShortCode(share);
  expect(code, share.shareUrl).not.toBeNull();

  return { share: share.shareId, code: String(code), page: `/v/${code}` };
}

async function publish(api: ApiClient, options?: Options) {
  const media = await upload(api, options);

  return { ...media, ...(await link(api, media.id)) };
}

async function showsPlayer(page: Page, media: { id: string; name: string }) {
  const { poster, play } = new VideoPlayer(page, media.id);

  await expect(
    page.getByRole('heading', { name: media.name, exact: true, level: 1 }),
  ).toBeVisible();
  await expect(poster).toBeVisible();
  await expect(poster).not.toHaveJSProperty('naturalWidth', 0);
  await expect(play).toBeVisible();
}

function metadata(page: Page, html: string) {
  return page.evaluate((source) => {
    const tags: Record<string, string[]> = {};
    const parsed = new DOMParser().parseFromString(source, 'text/html');
    for (const tag of parsed.querySelectorAll('meta')) {
      const key = tag.getAttribute('property') ?? tag.getAttribute('name');
      if (key) (tags[key] ??= []).push(tag.getAttribute('content') ?? '');
    }

    return tags;
  }, html);
}

test.describe('Video short code', { tag: ['@anonymous', '@sc-1694'] }, () => {
  for (const { visibility, ...options } of [
    {
      visibility: 'private',
      isPublic: false,
      description: 'Boats leaving the harbour',
    },
    { visibility: 'public', isPublic: true, description: '' },
  ]) {
    test(`plays a shared ${visibility} video for a guest who presses play`, async ({
      page,
      api,
    }) => {
      const media = await publish(api, options);
      const { size } = (await api.content.getMedia(media.id)).media;
      const requests: string[] = [];
      page.on('request', (request) => {
        if (new URL(request.url()).pathname.endsWith(media.name)) {
          requests.push(request.url());
        }
      });

      const response = await page.goto(media.page);

      expect(response?.status()).toBe(200);
      await expect(page).toHaveURL(media.page);
      await live(page);
      await showsPlayer(page, media);
      const block = page.getByTestId('video-details');
      for (const fact of [
        `${video.width}\u00d7${video.height}`,
        bytes(size),
        `0:0${video.seconds}`,
      ]) {
        await expect(block).toContainText(fact);
      }
      if (media.description) {
        await expect(page.getByText(media.description).first()).toBeVisible();
      }
      expect(requests).toEqual([]);
      expect((await api.content.getMedia(media.id)).views).toBe(0);

      const player = new VideoPlayer(page, media.id);
      await player.play.click();

      await expect
        .poll(() => player.current(), { timeout: timing.play })
        .toBeGreaterThan(0);
      expect(new URL((await player.state()).source).pathname).toBe(
        media.original,
      );
    });

    test(`describes a shared ${visibility} video to a crawler without reading the original`, async ({
      page,
      api,
    }) => {
      const media = await publish(api, options);
      const origin = new URL(resolveBaseURL()).origin;

      const response = await page.request.get(media.page, {
        headers: visitors.crawler,
        maxRedirects: 0,
      });

      expect(response.status()).toBe(200);
      const headers = response.headers();
      expect(headers['content-type']).toContain('text/html');
      expect(headers['x-frame-options']).toBeUndefined();
      expect(headers['content-security-policy'] ?? '').not.toContain(
        'frame-ancestors',
      );
      const html = await response.text();
      expect(html).not.toContain('summary_large_image');
      expect(await metadata(page, html)).toMatchObject({
        'og:type': ['video.other'],
        'og:url': [`${origin}${media.page}`],
        'og:title': [media.name],
        'og:description': [media.description],
        'og:image': [`${origin}${media.poster}`],
        'og:image:type': ['image/webp'],
        'og:image:width': [video.width],
        'og:image:height': [video.height],
        'og:video': [`${origin}${media.original}`],
        'og:video:type': [video.type],
        'og:video:width': [video.width],
        'og:video:height': [video.height],
        'video:duration': [video.seconds],
        'twitter:card': ['player'],
        'twitter:player': [`${origin}${media.page}`],
        'twitter:player:width': [video.width],
        'twitter:player:height': [video.height],
      });

      const poster = await page.request.get(media.poster);
      expect(poster.status()).toBe(200);
      expect(poster.headers()['content-type']).toBe('image/webp');
      const probe = await page.request.get(media.original, {
        headers: { Range: 'bytes=0-0' },
      });
      expect(probe.status()).toBe(206);
      expect(probe.headers()['content-type']).toBe(video.type);
      expect((await api.content.getMedia(media.id)).views).toBe(0);

      expect((await page.request.get(media.original)).status()).toBe(200);
      expect((await api.content.getMedia(media.id)).views).toBe(1);
    });

    test(`asks for the password of a locked ${visibility} video before it shows anything`, async ({
      page,
      sharePage,
      api,
    }) => {
      const media = await publish(api, {
        ...options,
        description: 'Boats behind a password',
      });
      await api.shares.setSharePassword(media.share, password);

      for (const [visitor, headers] of Object.entries(visitors)) {
        const response = await page.request.get(media.page, {
          headers,
          maxRedirects: 0,
        });
        expect(response.status(), visitor).toBe(200);
        const html = await response.text();
        for (const secret of [
          media.name,
          media.description,
          'og:video',
          'og:image',
          'twitter:player',
        ]) {
          expect(html, visitor).not.toContain(secret);
        }
      }

      await page.goto(media.page);
      await live(page);
      await expect(page).toHaveURL(media.page);
      await expect(sharePage.protectedHeading).toBeVisible();

      await sharePage.unlock('WrongPassword1!');
      await expect(await sharePage.waitForToast()).toContainText(
        'Incorrect password',
      );
      await expect(sharePage.protectedHeading).toBeVisible();

      await sharePage.unlock(password);
      await expect(sharePage.protectedHeading).toBeHidden();
      await showsPlayer(page, media);
      await expect(page).toHaveURL(media.page);
    });
  }

  for (const state of ['unpublished', 'expired'] as const) {
    test(`ends an ${state} video share where an ${state} image share ends`, async ({
      page,
      signIn,
      testUser,
      api,
    }) => {
      const media = await publish(api);
      const image = await link(api, await api.content.uploadImage());
      await page.goto(media.page);
      await expect(new VideoPlayer(page, media.id).play).toBeVisible();

      for (const { share } of [media, image]) {
        if (state === 'unpublished') {
          await api.shares.unpublishShare(share);
        } else {
          const moment = new Date((await api.serverTime()) + timing.expiry);
          await api.shares.setShareExpiration(share, moment.toISOString());
        }
      }

      const owner = await signIn(testUser);
      for (const visitor of [page, owner]) {
        for (const url of [`/i/${image.code}`, media.page]) {
          await expect(async () => {
            const response = await visitor.goto(url);
            expect(response?.status(), url).toBe(404);
            expect(new URL(visitor.url()).pathname).toBe(url);
          }).toPass({ timeout: timing.expired });
          await expect(
            visitor.getByRole('heading', { name: '404', exact: true }),
          ).toBeVisible();
          await expect(
            visitor.getByRole('heading', { name: 'Share unavailable' }),
          ).toHaveCount(0);
        }
      }
    });
  }

  test('leads the code of a video under /i/ to its page until the share closes', async ({
    page,
    request,
    api,
  }) => {
    const media = await publish(api);
    const wrong = `/i/${media.code}`;
    const target = {
      status: 302,
      location: `${new URL(resolveBaseURL()).origin}${media.page}`,
    };
    const missing = { status: 404, location: undefined };

    for (const [visitor, headers] of Object.entries(visitors)) {
      expect(await answer(request, wrong, headers), visitor).toEqual(target);
    }
    await page.goto(wrong);
    await expect(page).toHaveURL(media.page);
    await showsPlayer(page, media);

    await api.shares.setSharePassword(media.share, password);
    for (const [visitor, headers] of Object.entries(visitors)) {
      expect(await answer(request, wrong, headers), visitor).toEqual(target);
    }

    await api.shares.unpublishShare(media.share);
    for (const [visitor, headers] of Object.entries(visitors)) {
      expect(await answer(request, wrong, headers), visitor).toEqual(missing);
    }
  });

  test('answers an unknown or malformed code as the image short link does', async ({
    page,
    request,
  }) => {
    const unknown = randomBytes(8).toString('hex');

    for (const { code, status } of [
      { code: unknown, status: 404 },
      { code: '..%2Fapi%2Fhealth', status: 400 },
    ]) {
      for (const prefix of ['i', 'v']) {
        for (const headers of Object.values(visitors)) {
          expect(
            await answer(request, `/${prefix}/${code}`, headers),
            `/${prefix}/${code}`,
          ).toEqual({ status, location: undefined });
        }
      }
    }

    for (const prefix of ['i', 'v']) {
      await page.goto(`/${prefix}/${unknown}`);
      await expect(page).toHaveURL(`/${prefix}/${unknown}`);
      await expect(
        page.getByRole('heading', { name: '404', exact: true }),
      ).toBeVisible();
    }
  });
});
