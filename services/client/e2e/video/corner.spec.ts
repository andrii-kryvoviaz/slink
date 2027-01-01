import { expect, test } from '@e2e/fixtures/auth.fixture';
import { Locale } from '@e2e/helpers/Locale';
import { unique } from '@e2e/helpers/accounts';
import { lose } from '@e2e/helpers/poster';
import { provisionUser } from '@e2e/helpers/provisioning';
import { BookmarksPage } from '@e2e/pages/BookmarksPage';
import { ExplorePage } from '@e2e/pages/ExplorePage';
import { HistoryPage } from '@e2e/pages/HistoryPage';
import { LayoutControls } from '@e2e/pages/LayoutControls';
import type { Locator } from '@playwright/test';

const video = 'long.webm';
const wide = 'wide.webm';

async function overlap(first: Locator, second: Locator) {
  const one = await first.boundingBox();
  const two = await second.boundingBox();

  if (!one || !two) {
    return true;
  }

  return (
    Math.min(one.x + one.width, two.x + two.width) - Math.max(one.x, two.x) >
      1 &&
    Math.min(one.y + one.height, two.y + two.height) - Math.max(one.y, two.y) >
      1
  );
}

const duration = (card: Locator) =>
  card.getByText('1:02:05', { exact: true }).first().locator('..');

async function spills(badge: Locator, poster: Locator) {
  const inner = await badge.boundingBox();
  const outer = await poster.boundingBox();

  if (!inner || !outer) {
    return true;
  }

  return inner.x + inner.width > outer.x + outer.width + 1;
}

const clipped = (element: Locator) =>
  element.evaluate((node) => node.scrollWidth > node.clientWidth);

async function wider(element: Locator) {
  const box = await element.boundingBox();

  return box !== null && box.width > box.height;
}

const notices = [
  { language: 'ja', text: 'メディアを利用できません', name: '動画' },
  { language: 'zh', text: '媒体不可用', name: '视频' },
  { language: 'uk', text: 'Файл недоступний', name: 'Відео' },
  { language: 'de', text: 'Datei nicht verfügbar', name: 'Video' },
  { language: 'es', text: 'Archivo no disponible', name: 'Vídeo' },
  { language: 'fr', text: 'Média indisponible', name: 'Vidéo' },
  { language: 'it', text: 'Contenuto non disponibile', name: 'Video' },
  { language: 'pl', text: 'Plik niedostępny', name: 'Wideo' },
];

test.describe('Video tile corner', { tag: ['@serial', '@sc-1689'] }, () => {
  test('keeps a long duration off the license and the notice on a narrow card', async ({
    signIn,
    settingsApi,
  }) => {
    await settingsApi.set('media', { enableLicensing: true });
    const account = unique('corner');
    const user = await provisionUser(account);
    const id = await user.content.uploadVideo(video, { isPublic: true });
    const { displayName } = (await user.users.getMe()).data;
    const page = await signIn(account);
    await page.setViewportSize({ width: 768, height: 800 });
    await lose(page, id);
    await new LayoutControls(page).setSettingCookie(
      'explore',
      JSON.stringify({ viewMode: 'grid' }),
    );
    await page.goto(`${ExplorePage.URL}?search=${displayName}&searchBy=user`);

    const card = new ExplorePage(page).cardFor(id);
    const notice = card.getByText('Media unavailable');
    const license = card.getByText('All Rights Reserved').first();
    await expect(notice).toBeVisible();
    await expect(license).toBeVisible();
    await expect.poll(() => overlap(duration(card), notice)).toBe(false);
    await expect.poll(() => overlap(duration(card), license)).toBe(false);
  });

  test('keeps the duration and play mark clear on a wide video card', async ({
    signIn,
    settingsApi,
  }) => {
    await settingsApi.set('media', { enableLicensing: true });
    const account = unique('corner');
    const user = await provisionUser(account);
    const id = await user.content.uploadVideo(wide, { isPublic: true });
    const { displayName } = (await user.users.getMe()).data;
    const page = await signIn(account);
    await page.setViewportSize({ width: 768, height: 800 });
    await new LayoutControls(page).setSettingCookie(
      'explore',
      JSON.stringify({ viewMode: 'grid' }),
    );
    await page.goto(`${ExplorePage.URL}?search=${displayName}&searchBy=user`);

    const card = new ExplorePage(page).cardFor(id);
    const poster = card.locator(`img[src*="${id}.webp"]`);
    const license = card.getByText('All Rights Reserved').first();
    const dimensions = card.getByText('128×36').first();
    const mark = card.getByRole('img', { name: 'Video' });
    await expect(poster).toBeVisible();
    await expect(license).toBeVisible();
    await expect(dimensions).toBeVisible();
    await expect(duration(card)).toBeVisible();

    for (const badge of [duration(card), mark]) {
      await expect.poll(() => overlap(badge, license)).toBe(false);
      await expect.poll(() => overlap(badge, dimensions)).toBe(false);
    }
  });

  test('keeps the notice clear of the badges on a wide video card', async ({
    signIn,
    settingsApi,
  }) => {
    await settingsApi.set('media', { enableLicensing: true });
    const account = unique('corner');
    const user = await provisionUser(account);
    const id = await user.content.uploadVideo(wide, { isPublic: true });
    const { displayName } = (await user.users.getMe()).data;
    const page = await signIn(account);
    await page.setViewportSize({ width: 768, height: 800 });
    await lose(page, id);
    await new LayoutControls(page).setSettingCookie(
      'explore',
      JSON.stringify({ viewMode: 'grid' }),
    );
    await page.goto(`${ExplorePage.URL}?search=${displayName}&searchBy=user`);

    const card = new ExplorePage(page).cardFor(id);
    const notice = card.getByText('Media unavailable');
    const license = card.getByText('All Rights Reserved').first();
    const dimensions = card.getByText('128×36').first();
    const mark = card.getByRole('img', { name: 'Video' });
    await expect(notice).toBeVisible();
    await expect(license).toBeVisible();
    await expect(dimensions).toBeVisible();

    for (const badge of [dimensions, license, mark, duration(card)]) {
      await expect.poll(() => overlap(notice, badge)).toBe(false);
    }
  });

  test('keeps the notice clear of the card actions on a wide video card', async ({
    signIn,
  }) => {
    const account = unique('corner');
    const user = await provisionUser(account);
    const id = await user.content.uploadVideo(wide, { isPublic: true });
    const { displayName } = (await user.users.getMe()).data;
    const page = await signIn(account);
    await page.setViewportSize({ width: 768, height: 800 });
    await lose(page, id);
    const layout = new LayoutControls(page);

    await test.step('explore', async () => {
      await layout.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode: 'grid' }),
      );
      await page.goto(`${ExplorePage.URL}?search=${displayName}&searchBy=user`);

      const card = new ExplorePage(page).cardFor(id);
      const notice = card.getByText('Media unavailable');
      await expect(notice).toBeVisible();
      await card.hover();

      for (const name of ['Download', 'Copy link', 'Copy link options']) {
        const action = card.getByLabel(name, { exact: true });
        await expect(action).toBeVisible();
        await expect.poll(() => overlap(notice, action)).toBe(false);
      }
    });

    await test.step('history', async () => {
      await layout.setSettingCookie(
        'history',
        JSON.stringify({ viewMode: 'grid' }),
      );
      const history = new HistoryPage(page);
      await history.goto();

      const card = history.cardFor(id);
      const notice = card.getByText('Media unavailable');
      const toolbar = card.getByRole('toolbar', { name: 'Media actions' });
      await expect(notice).toBeVisible();
      await card.hover();
      await expect(toolbar).toBeVisible();
      await expect.poll(() => overlap(notice, toolbar)).toBe(false);
    });
  });

  test('wraps the notice only when it must in every script', async ({
    signIn,
  }) => {
    const account = unique('corner');
    const user = await provisionUser(account);
    const id = await user.content.uploadVideo(wide, { isPublic: true });
    const { displayName } = (await user.users.getMe()).data;
    const page = await signIn(account);
    await page.setViewportSize({ width: 768, height: 800 });
    await lose(page, id);
    await new LayoutControls(page).setSettingCookie(
      'explore',
      JSON.stringify({ viewMode: 'grid' }),
    );
    const locale = new Locale(page, user);

    for (const { language, text, name } of notices) {
      await test.step(language, async () => {
        await locale.set(language);
        await page.goto(
          `${ExplorePage.URL}?search=${displayName}&searchBy=user`,
        );

        const card = new ExplorePage(page).cardFor(id);
        const notice = card.getByText(text);
        const mark = card.getByRole('img', { name });
        await expect(notice).toBeVisible();
        await expect(mark).toBeVisible();
        await expect.poll(() => wider(notice)).toBe(true);
        await expect.poll(() => clipped(notice)).toBe(false);
        await expect.poll(() => overlap(notice, mark)).toBe(false);
      });
    }
  });

  test('keeps a long duration off the saved date on a bookmarks row', async ({
    signIn,
  }) => {
    const owner = await provisionUser(unique('corner'));
    const id = await owner.content.uploadVideo(video, { isPublic: true });
    const account = unique('saver');
    const viewer = await provisionUser(account);
    await viewer.content.bookmarkMedia(id);
    await viewer.content.getMediaContent(id, 'webm', {});
    const page = await signIn(account);
    await page.setViewportSize({ width: 1024, height: 768 });
    await new LayoutControls(page).setSettingCookie(
      'bookmarks',
      JSON.stringify({ viewMode: 'list' }),
    );
    const bookmarks = new BookmarksPage(page);
    await bookmarks.goto();

    const card = bookmarks.cardFor(id);
    const saved = card.getByRole('img', { name: /^Saved on/ });
    const mark = card.getByRole('img', { name: 'Video' });
    await expect(duration(card)).toBeVisible();
    await expect(saved).toBeVisible();
    await expect(card.getByText(/^1$/)).toBeVisible();
    await expect.poll(() => overlap(duration(card), saved)).toBe(false);
    await expect.poll(() => overlap(mark, saved)).toBe(false);
    await expect.poll(() => overlap(duration(card), mark)).toBe(false);

    const poster = card.locator(`img[src*="${id}"]`);
    for (const width of [1024, 900]) {
      await page.setViewportSize({ width, height: 768 });
      await expect.poll(() => spills(duration(card), poster)).toBe(false);
      await expect.poll(() => overlap(duration(card), saved)).toBe(false);
    }
  });
});
