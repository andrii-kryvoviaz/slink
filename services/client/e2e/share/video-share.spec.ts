import { expect, test } from '@e2e/fixtures/auth.fixture';
import { unique } from '@e2e/helpers/accounts';
import { gate } from '@e2e/helpers/gate';
import { provisionUser } from '@e2e/helpers/provisioning';
import { live } from '@e2e/helpers/ssr';
import type { MediaInfoPage } from '@e2e/pages/MediaInfoPage';
import { SharePage } from '@e2e/pages/SharePage';
import { SharesPage } from '@e2e/pages/SharesPage';
import { VideoPlayer } from '@e2e/pages/VideoPlayer';
import type { Browser, Page } from '@playwright/test';

const sample = 'sample.webm';

const timing = { expiry: 3 * 1000, unavailable: 15000 } as const;
const limits = { thumbnail: '96' } as const;
const narrow = { width: 390, height: 844 } as const;
const offered = {
  video: ['Direct Link', 'Markdown', 'BBCode', 'HTML'],
  png: ['Original (PNG)', 'JPG', 'WebP', 'AVIF'],
} as const;

function clipboard(page: Page) {
  return page.evaluate(() => navigator.clipboard.readText());
}

function shortLink(page: Page) {
  return new RegExp(`^${new URL(page.url()).origin}/v/[^/?#]+$`);
}

function panelFormat(page: Page) {
  return page.getByRole('button', { name: /^(Link|MD|BB|HTML|Image)$/ });
}

async function copyFromPanel(page: Page, info: MediaInfoPage, format: string) {
  await panelFormat(page).click();
  await page.getByRole('menuitem', { name: format }).click();
  await info.copyShareLinkButton.click();
  await expect(info.copiedShareLinkButton).toBeVisible();
}

async function expectVideoMenu(page: Page) {
  for (const name of offered.video) {
    await expect(page.getByRole('menuitem', { name })).toBeVisible();
  }
  await expect(
    page.getByRole('menuitem', { name: 'Image Content' }),
  ).toHaveCount(0);
}

async function expectPlayableElement(
  page: Page,
  browser: Browser,
  videoId: string,
) {
  await expect.poll(() => clipboard(page)).toContain('<video');
  const elements = await page.evaluate(
    (html) =>
      Array.from(
        new DOMParser().parseFromString(html, 'text/html').body.children,
        (element) => ({
          tag: element.tagName,
          src: element.getAttribute('src'),
          poster: element.getAttribute('poster'),
          preload: element.getAttribute('preload'),
        }),
      ),
    await clipboard(page),
  );
  const { origin } = new URL(page.url());
  const original = `${origin}/media/${videoId}.webm`;
  const poster = `${origin}/media/${videoId}.webp`;
  expect(elements).toEqual([
    { tag: 'VIDEO', src: original, poster, preload: 'none' },
  ]);

  await using guest = await browser.newContext({ storageState: undefined });
  const still = await guest.request.get(poster);
  expect(still.status()).toBe(200);
  expect(still.headers()['content-type']).toContain('image/');
  const video = await guest.request.get(original);
  expect([200, 206]).toContain(video.status());
  expect(video.headers()['content-type']).toContain('video/webm');
}

async function expectLink(page: Page, link: string, name: string) {
  await expect.poll(() => clipboard(page)).toContain('<a');
  const elements = await page.evaluate(
    (html) =>
      Array.from(
        new DOMParser().parseFromString(html, 'text/html').body.children,
        (element) => ({
          tag: element.tagName,
          href: element.getAttribute('href'),
          text: element.textContent,
        }),
      ),
    await clipboard(page),
  );
  expect(elements).toEqual([{ tag: 'A', href: link, text: name }]);
}

test.use({
  permissions: ['clipboard-read', 'clipboard-write'],
});

test.describe('Video share', { tag: '@sc-1696' }, () => {
  test('copies a short link that opens the public page of the video', async ({
    api,
    page,
    browser,
    mediaInfoPage,
  }) => {
    const videoId = await api.content.uploadVideo(sample);

    await mediaInfoPage.goto(videoId);
    await live(page);
    await expect(mediaInfoPage.shareLinkInput).toHaveValue(shortLink(page));
    const link = await mediaInfoPage.shareLinkInput.inputValue();
    await mediaInfoPage.copyShareLinkButton.click();
    await expect(mediaInfoPage.copiedShareLinkButton).toBeVisible();
    expect(await clipboard(page)).toBe(link);

    await using context = await browser.newContext({ storageState: undefined });
    const guest = await context.newPage();
    const player = new VideoPlayer(guest, videoId);
    await guest.goto(link);

    await expect(player.poster).toBeVisible();
    await expect(player.play).toBeVisible();
    await expect(guest).toHaveURL(link);
  });

  test('applies the password and expiry set in the share panel', async ({
    api,
    page,
    browser,
    mediaInfoPage,
  }) => {
    const videoId = await api.content.uploadVideo(sample);
    const password = 'Video share password';

    await mediaInfoPage.goto(videoId);
    await live(page);
    await expect(mediaInfoPage.shareLinkInput).toHaveValue(shortLink(page));
    const link = await mediaInfoPage.shareLinkInput.inputValue();
    await page.getByRole('button', { name: 'Expiration', exact: true }).click();
    await page.getByRole('button', { name: '7 days', exact: true }).click();
    await expect(
      page.getByRole('button', { name: 'Remove expiration', exact: true }),
    ).toBeVisible();
    await page.getByRole('button', { name: 'Password', exact: true }).click();
    await page.getByPlaceholder('Enter a password').fill(password);
    await page.getByRole('button', { name: 'Set', exact: true }).click();
    await expect(
      page.getByRole('button', { name: 'Remove password', exact: true }),
    ).toBeVisible();
    await mediaInfoPage.copyShareLinkButton.click();
    await expect(mediaInfoPage.copiedShareLinkButton).toBeVisible();

    const share = await api.shares.createMediaShare(videoId);
    expect(share.requiresPassword).toBe(true);
    expect(share.expiresAt).not.toBeNull();

    await using context = await browser.newContext({ storageState: undefined });
    const guest = await context.newPage();
    const locked = new SharePage(guest);
    const player = new VideoPlayer(guest, videoId);
    await guest.goto(link);
    await live(guest);
    await locked.unlock(password);

    await expect(player.play).toBeVisible();
    await expect(guest).toHaveURL(link);

    const expiresAt = new Date((await api.serverTime()) + timing.expiry);
    await api.shares.setShareExpiration(share.shareId, expiresAt.toISOString());

    await expect(async () => {
      const response = await guest.goto(link);
      expect(response?.status()).toBe(404);
    }).toPass({ timeout: timing.unavailable });
    await expect(
      guest.getByRole('heading', { name: '404', exact: true }),
    ).toBeVisible();
    await expect(locked.unavailableHeading).toHaveCount(0);
  });

  test('shows the poster thumbnail on My Shares and filters by type', async ({
    signIn,
  }) => {
    const owner = unique('video-links');
    const api = await provisionUser(owner);
    const imageId = await api.content.uploadImage();
    const videoId = await api.content.uploadVideo(sample);
    const name = unique('video-set').username;
    const collectionId = await api.content.createCollection({ name });
    await api.shares.publishMediaShare(imageId);
    await api.shares.publishMediaShare(videoId);
    await api.shares.publishCollectionShare(collectionId);
    const { fileName } = await api.content.getMediaDetail(videoId);

    const page = await signIn(owner);
    const shares = new SharesPage(page);
    await shares.goto();
    await live(page);

    const rows = page.locator('main tbody tr');
    const imageRow = shares.rowForMedia(imageId);
    const videoRow = shares.rowForMedia(videoId);
    const collectionRow = shares.rowByName(name);
    await expect(rows).toHaveCount(3);
    await expect(videoRow).toContainText(fileName);

    const poster = videoRow.locator(`img[src*="${videoId}"]`);
    await expect(poster).toBeVisible();
    const source = new URL(
      (await poster.getAttribute('src')) ?? '',
      page.url(),
    );
    expect(source.pathname).toMatch(/\.webp$/);
    expect(source.searchParams.get('width')).toBe(limits.thumbnail);
    expect(source.searchParams.get('height')).toBe(limits.thumbnail);
    await expect
      .poll(() =>
        poster.evaluate((image: HTMLImageElement) => image.naturalWidth),
      )
      .toBeGreaterThan(0);

    const choose = async (current: string, next: string) => {
      const option = page.getByRole('option', { name: next });
      await shares.clickUntil(
        page.getByRole('combobox').filter({ hasText: current }),
        option,
      );
      await option.click();
    };

    await choose('All types', 'Videos');
    await expect(rows).toHaveCount(1);
    await expect(videoRow).toHaveCount(1);

    await choose('Videos', 'Images');
    await expect(rows).toHaveCount(1);
    await expect(imageRow).toHaveCount(1);

    await choose('Images', 'Collections');
    await expect(rows).toHaveCount(1);
    await expect(collectionRow).toHaveCount(1);
  });

  test('copies a video as links or a video element, never as a picture', async ({
    api,
    page,
    browser,
    historyPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    const videoId = await api.content.uploadVideo(sample);
    const { fileName } = await api.content.getMediaDetail(videoId);
    const { shareUrl } = await api.shares.createMediaShare(videoId);

    await historyPage.useListView();
    await historyPage.goto();
    await live(page);
    expect(shareUrl).toMatch(shortLink(page));

    await historyPage.copyAs(videoId, 'HTML');
    await expectPlayableElement(page, browser, videoId);

    for (const { format, text } of [
      { format: 'Direct Link', text: shareUrl },
      { format: 'Markdown', text: `[${fileName}](${shareUrl})` },
      { format: 'BBCode', text: `[url]${shareUrl}[/url]` },
    ]) {
      await historyPage.copyAs(videoId, format);
      await expect.poll(() => clipboard(page), { message: format }).toBe(text);
    }

    await historyPage.copyImageContent(imageId);
    await expect(async () => {
      expect(await historyPage.clipboardImageTypes()).toContain('image/png');
    }).toPass();
    await historyPage
      .cardFor(videoId)
      .getByRole('button', { name: /^Copy (\w+ )?link$/ })
      .filter({ visible: true })
      .click();
    await expect.poll(() => clipboard(page)).toBe(shareUrl);
  });

  test('copies a video from the share panel of its media page', async ({
    api,
    page,
    browser,
    mediaInfoPage,
  }) => {
    const videoId = await api.content.uploadVideo(sample);
    const { fileName } = await api.content.getMediaDetail(videoId);

    await mediaInfoPage.goto(videoId);
    await live(page);
    await expect(mediaInfoPage.shareLinkInput).toHaveValue(shortLink(page));
    const link = await mediaInfoPage.shareLinkInput.inputValue();

    await copyFromPanel(page, mediaInfoPage, 'HTML');
    await expectPlayableElement(page, browser, videoId);

    for (const { format, text } of [
      { format: 'Markdown', text: `[${fileName}](${link})` },
      { format: 'BBCode', text: `[url]${link}[/url]` },
      { format: 'Direct Link', text: link },
    ]) {
      await copyFromPanel(page, mediaInfoPage, format);
      await expect.poll(() => clipboard(page), { message: format }).toBe(text);
    }
  });

  test('copies HTML as a link to the page only while the video has a password', async ({
    api,
    page,
    browser,
    historyPage,
    mediaInfoPage,
  }) => {
    const videoId = await api.content.uploadVideo(sample);
    const { fileName } = await api.content.getMediaDetail(videoId);
    const { shareId, shareUrl } = await api.shares.createMediaShare(videoId);
    await historyPage.useListView();

    for (const { name, open, copy } of [
      {
        name: 'History',
        open: () => historyPage.goto(),
        copy: () => historyPage.copyAs(videoId, 'HTML'),
      },
      {
        name: 'share panel',
        open: () => mediaInfoPage.goto(videoId),
        copy: () => copyFromPanel(page, mediaInfoPage, 'HTML'),
      },
    ]) {
      await test.step(name, async () => {
        await open();
        await live(page);
        await copy();
        await expectPlayableElement(page, browser, videoId);

        await api.shares.setSharePassword(shareId, 'Video share password');
        await copy();
        await expectLink(page, shareUrl, fileName);

        await api.shares.setSharePassword(shareId, null);
        await copy();
        await expectPlayableElement(page, browser, videoId);
      });
    }
  });

  test('reports an HTML copy whose password state cannot be read', async ({
    api,
    page,
    historyPage,
  }) => {
    const videoId = await api.content.uploadVideo(sample);
    await historyPage.useListView();
    await historyPage.goto();
    await live(page);
    const { started, release } = await gate(
      page,
      (url) => url.pathname.endsWith('/publish'),
      'PUT',
    );
    await historyPage.copyAs(videoId, 'HTML');
    await started;
    await page.route(
      (url) => url.pathname === `/api/media/${videoId}/shares`,
      (route) => route.fulfill({ status: 500 }),
      { times: 1 },
    );
    release();

    await expect(
      page
        .locator('[data-sonner-toast]')
        .filter({ hasText: 'Something went wrong' }),
    ).toHaveCount(1);
  });

  test('offers no image content in any copy menu of a video', async ({
    api,
    page,
    explorePage,
    historyPage,
    mediaInfoPage,
  }) => {
    const imageId = await api.content.uploadImage();
    const videoId = await api.content.uploadVideo(sample, { isPublic: true });
    const conversions = page.getByRole('radiogroup', {
      name: 'Image format selection',
    });

    await mediaInfoPage.goto(imageId);
    await live(page);
    await expect(conversions.getByRole('radio')).toHaveText([...offered.png]);

    await mediaInfoPage.goto(videoId);
    await live(page);
    await expect(mediaInfoPage.shareLinkInput).toHaveValue(shortLink(page));
    await expect(conversions).toHaveCount(0);
    await panelFormat(page).click();
    await expectVideoMenu(page);

    const { displayName } = (await api.users.getMe()).data;
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    await live(page);
    await explorePage.clickUntil(
      explorePage
        .cardFor(videoId)
        .getByRole('button', { name: 'Copy link options' }),
      page.getByRole('menuitem', { name: 'HTML' }),
    );
    await expectVideoMenu(page);

    await historyPage.useListView();
    await historyPage.goto();
    await live(page);
    await historyPage.openCopyMenu(videoId, 'HTML');
    await expectVideoMenu(page);

    await page.setViewportSize(narrow);
    await historyPage.goto();
    await live(page);
    await historyPage.openOverflowCopy(videoId, 'HTML');
    await expectVideoMenu(page);
  });
});
