import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import type { ApiClient } from '../helpers/api';
import type { HistoryPage } from '../pages/HistoryPage';

type InjectedWindow = Window & { __altInjected?: boolean };

interface Seed {
  ids: { plain: string; described: string; captioned: string };
  alt: string;
  description: string;
}

const historyViews = {
  grid: (history: HistoryPage) => history.useGridView(),
  list: (history: HistoryPage) => history.useListView(),
  table: (history: HistoryPage) => history.useTableView(),
} as const;

const stamp = () => `${Date.now()}-${Math.random().toString(36).slice(2)}`;

async function seed(api: ApiClient, isPublic: boolean): Promise<Seed> {
  const suffix = stamp();
  const [plain, described, captioned] = await Promise.all([
    api.content.uploadImage({ isPublic }),
    api.content.uploadImage({ isPublic }),
    api.content.uploadImage({ isPublic }),
  ]);
  const alt = `Fishing boats moored at a pier ${suffix}`;
  const description = `Don't <b>miss</b> the harbour ${suffix}`;

  await api.content.updateMedia(described, { description });
  await api.content.updateMedia(captioned, {
    description: `Overridden description ${suffix}`,
    alt,
  });

  return { ids: { plain, described, captioned }, alt, description };
}

async function expectAlt(page: Page, imageId: string, alt: string) {
  const images = page.locator(`main img[src*="${imageId}"]`);

  await expect(images.first()).toBeAttached();

  for (const image of await images.all()) {
    await expect(image).toHaveAttribute('alt', alt);
  }
}

async function expectRawAlt(page: Page, seeded: Seed) {
  await expectAlt(page, seeded.ids.captioned, seeded.alt);
  await expectAlt(page, seeded.ids.described, '');
  await expectAlt(page, seeded.ids.plain, '');
}

async function expectInert(page: Page, payload: string) {
  await expect(page.getByText(payload, { exact: true })).toBeVisible();
  await expect(
    page.getByRole('img', { name: 'injected', exact: true }),
  ).toHaveCount(0);
  expect(
    await page.evaluate(() => (window as InjectedWindow).__altInjected),
  ).toBeUndefined();
}

test.describe('Image alt text', () => {
  for (const view of ['grid', 'list'] as const) {
    test(`explore ${view} renders the stored alt and description`, async ({
      page,
      actor,
      layoutControls,
    }) => {
      const owner = await actor('alt');
      const seeded = await seed(owner, true);
      const { displayName } = (await owner.users.getMe()).data;

      await layoutControls.setSettingCookie(
        'explore',
        JSON.stringify({ viewMode: view }),
      );
      await page.goto(`/explore?search=${displayName}&searchBy=user`);

      await expectRawAlt(page, seeded);
      await expect(
        page.getByText(seeded.description, { exact: true }),
      ).toBeVisible();
    });
  }

  for (const [view, use] of Object.entries(historyViews)) {
    test(`history ${view} renders the stored alt`, async ({
      api,
      historyPage,
    }) => {
      const seeded = await seed(api, false);

      await use(historyPage);
      await historyPage.goto();

      await expectRawAlt(historyPage.page, seeded);
    });
  }

  test('info preview shows saved alt text without a reload', async ({
    api,
    page,
    mediaInfoPage,
  }) => {
    const imageId = await api.content.uploadImage();
    const suffix = stamp();
    const description = `Lighthouse on a cliff ${suffix}`;
    const alt = `White lighthouse above the sea ${suffix}`;
    const preview = (name: string) =>
      page.getByRole('img', { name, exact: true });

    await mediaInfoPage.goto(imageId);
    await mediaInfoPage.saveDescription(description);
    await expect(
      page.getByText(description, { exact: true }).first(),
    ).toBeVisible();
    await expect(preview(description)).toHaveCount(0);

    await mediaInfoPage.saveAlt(alt);
    await expect(preview(alt)).toBeVisible();
  });

  test(
    'saving one text field on the info page keeps the other',
    { tag: '@sc-1223' },
    async ({ api, page, mediaInfoPage }) => {
      const suffix = stamp();
      const description = `Fog over the harbour ${suffix}`;
      const alt = `Harbour wall in fog ${suffix}`;
      const text = page.getByText(description, { exact: true }).first();
      const preview = page.getByRole('img', { name: alt, exact: true });

      await mediaInfoPage.goto(await api.content.uploadImage());
      await mediaInfoPage.saveDescription(description);
      await expect(text).toBeVisible();
      await mediaInfoPage.saveAlt(alt);
      await expect(preview).toBeVisible();
      await expect(text).toBeVisible();

      const captioned = await api.content.uploadImage();
      await api.content.updateMedia(captioned, { alt });
      await mediaInfoPage.goto(captioned);
      await expect(preview).toBeVisible();
      await mediaInfoPage.saveDescription(description);
      await expect(text).toBeVisible();
      await expect(preview).toBeVisible();
    },
  );

  test(
    'info hero shows the large preview with its dimensions and no new tab link',
    { tag: '@sc-1223' },
    async ({ api, page, mediaInfoPage }) => {
      const imageId = await api.content.uploadImage();
      const { data } = await api.content.getMediaResponse(imageId);
      const { width, height } = (
        data as { media: { width: number; height: number } }
      ).media;

      await mediaInfoPage.goto(imageId);
      const hero = page.locator('main img[fetchpriority="high"]');
      await expect(hero).toHaveCount(1);
      await expect(hero).toHaveAttribute(
        'src',
        new RegExp(`${imageId}.*width=1600`),
      );
      await expect(
        page.getByText(`${width}×${height}`, { exact: true }).first(),
      ).toBeVisible();
      await expect(page.locator('main a[target="_blank"] img')).toHaveCount(0);
      await expect(
        page.locator(`main a[target="_blank"][href*="${imageId}"]`),
      ).toHaveCount(0);
    },
  );

  for (const field of ['alt', 'description'] as const) {
    test(`markup saved as ${field} is shown as text and never rendered`, async ({
      api,
      page,
      mediaInfoPage,
    }) => {
      const imageId = await api.content.uploadImage();
      const payload =
        '<img src="x" alt="injected" onerror="window.__altInjected = true">';
      const save = {
        alt: () => mediaInfoPage.saveAlt(payload),
        description: () => mediaInfoPage.saveDescription(payload),
      }[field];

      await mediaInfoPage.goto(imageId);

      const patched = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname === `/api/media/${imageId}` &&
          response.request().method() === 'PATCH',
      );
      await save();
      expect((await patched).ok()).toBe(true);

      await expectInert(page, payload);

      await page.reload();
      await expectInert(page, payload);
    });
  }
});
