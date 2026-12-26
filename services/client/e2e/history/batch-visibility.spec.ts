import type { BrowserContext, Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import type { ApiClient } from '../helpers/api';
import { capture, changes, items } from '../helpers/explore';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { HistoryPage } from '../pages/HistoryPage';

const limits = { images: 5, selected: 3 } as const;
const timing = { visibility: 15000 } as const;

test.describe('History batch visibility', { tag: '@sc-1720' }, () => {
  let context: BrowserContext;
  let page: Page;
  let historyPage: HistoryPage;
  let api: ApiClient;

  const upload = (...publicity: boolean[]) =>
    Promise.all(
      publicity.map((isPublic) => api.content.uploadImage({ isPublic })),
    );

  const published = (ids: string[]) =>
    Promise.all(ids.map((id) => api.content.getImageVisibility(id)));

  test.beforeEach(async ({ browser }) => {
    const account = unique('vis');
    api = await provisionUser(account);
    context = await signInContext(browser, account);
    page = await context.newPage();
    historyPage = new HistoryPage(page);
    await historyPage.useGridView();
  });

  test.afterEach(async () => {
    await context?.close();
  });

  test('one request makes the selected images public in place', async () => {
    await upload(...Array.from({ length: limits.images }, () => false));
    await historyPage.goto();
    await expect(historyPage.gridCards).toHaveCount(limits.images);
    const before = await historyPage.visibleImageIds();
    const selected = before.slice(0, limits.selected);
    const sent = capture(page);

    await historyPage.selectCards(...selected);
    const changed = page.waitForResponse((response) =>
      changes(response.request(), 'POST'),
    );
    await historyPage.setVisibility('public');
    expect((await changed).ok()).toBe(true);

    await expect(historyPage.actionBar).toBeHidden();
    await expect(historyPage.gridCards).toHaveCount(limits.images);
    expect((await historyPage.visibleImageIds()).toSorted()).toEqual(
      before.toSorted(),
    );
    await expect
      .poll(() => published(before), { timeout: timing.visibility })
      .toEqual(before.map((id) => selected.includes(id)));
    expect(sent).toEqual([
      {
        method: 'POST',
        body: { resourceIds: expect.arrayContaining(selected) },
      },
    ]);
  });

  test('Make Private sends the whole selection in one request', async () => {
    const [first, hidden, second, untouched] = await upload(
      true,
      false,
      true,
      true,
    );
    await historyPage.goto();
    const sent = capture(page);

    await historyPage.selectCards(first, hidden, second);
    const changed = page.waitForResponse((response) =>
      changes(response.request(), 'DELETE'),
    );
    await historyPage.setVisibility('private');
    expect((await changed).ok()).toBe(true);

    await expect(historyPage.actionBar).toBeHidden();
    await expect
      .poll(() => published([first, hidden, second, untouched]), {
        timeout: timing.visibility,
      })
      .toEqual([false, false, false, true]);
    expect(sent).toHaveLength(1);
    const { resourceIds } = sent[0].body as { resourceIds: string[] };
    expect(resourceIds.toSorted()).toEqual([first, hidden, second].toSorted());
  });

  test('Make Private goes on when an image was made private elsewhere', async () => {
    const [first, stale, second] = await upload(true, true, true);
    await historyPage.goto();
    await historyPage.selectCards(first, stale, second);
    await api.content.setMediaVisibility([stale], false);

    await historyPage.setVisibility('private');

    await expect(
      page.getByText('Successfully updated 3 images', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText(/^Failed to update/)).toHaveCount(0);
    await expect(historyPage.actionBar).toBeHidden();
    expect(await published([first, stale, second])).toEqual([
      false,
      false,
      false,
    ]);
    for (const id of [first, stale, second]) {
      await historyPage.cardFor(id).getByRole('status').hover();
      await expect(
        page.getByText('This image is private', { exact: true }),
      ).toBeVisible();
      await page.mouse.move(0, 0);
      await expect(page.getByText('This image is private')).toBeHidden();
    }
  });

  test('Make Private reaches an image that was made public elsewhere', async () => {
    const [stale, shown] = await upload(false, true);
    await historyPage.goto();
    await historyPage.selectCards(stale, shown);
    await api.content.setMediaVisibility([stale], true);

    await historyPage.setVisibility('private');

    await expect(
      page.getByText('Successfully updated 2 images', { exact: true }),
    ).toBeVisible();
    expect(await published([stale, shown])).toEqual([false, false]);
  });

  test('Make Private reaches a selection that the page shows as private', async () => {
    const [stale] = await upload(false);
    await historyPage.goto();
    await historyPage.selectCards(stale);
    await api.content.setMediaVisibility([stale], true);

    await historyPage.setVisibility('private');

    await expect(
      page.getByText('Successfully updated 1 image', { exact: true }),
    ).toBeVisible();
    expect(await published([stale])).toEqual([false]);
  });

  test('Make Public goes on without an image that was deleted elsewhere', async () => {
    const [kept, gone] = await upload(false, false);
    await historyPage.goto();
    await historyPage.selectCards(kept, gone);
    await api.content.deleteImage(gone);

    await historyPage.setVisibility('public');

    await expect(
      page.getByText('Successfully updated 1 image', { exact: true }),
    ).toBeVisible();
    await expect(
      page.getByText('Failed to update 1 image', { exact: true }),
    ).toBeVisible();
    expect(await published([kept])).toEqual([true]);
    await expect(historyPage.cardFor(gone)).toBeHidden();
    await expect(historyPage.actionBar).toBeHidden();
    await historyPage.cardFor(kept).getByRole('status').hover();
    await expect(
      page.getByText('This image is publicly visible', { exact: true }),
    ).toBeVisible();
  });

  test('a selection that was deleted elsewhere is reported and leaves the page', async () => {
    const [kept, gone] = await upload(true, true);
    await historyPage.goto();
    await historyPage.selectCards(gone);
    await api.content.deleteImage(gone);

    await historyPage.setVisibility('private');

    await expect(
      page.getByText('Failed to update 1 image', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText(/^Successfully updated/)).toHaveCount(0);
    await expect(historyPage.cardFor(gone)).toBeHidden();
    await expect(historyPage.actionBar).toBeHidden();
    expect(await published([kept])).toEqual([true]);
  });

  test('a refused change leaves every image as it was and says so', async () => {
    const images = await upload(false, false);
    await historyPage.goto();
    await historyPage.selectCards(...images);
    await page.route(
      `**${items}`,
      (route) =>
        route.fulfill({ status: 503, json: { message: 'Test refusal' } }),
      { times: 1 },
    );

    const refused = page.waitForResponse((response) =>
      changes(response.request(), 'POST'),
    );
    const overlay = await historyPage.openVisibility();
    await overlay.getByRole('button', { name: 'Make Public' }).click();
    expect((await refused).status()).toBe(503);

    await expect(
      page.getByText('Failed to update visibility. Please try again later.', {
        exact: true,
      }),
    ).toBeVisible();
    await expect(
      historyPage.actionBar.getByText('2 selected', { exact: true }),
    ).toBeVisible();
    expect(await published(images)).toEqual([false, false]);
    await page.keyboard.press('Escape');
    for (const id of images) {
      await historyPage.cardFor(id).getByRole('status').hover();
      await expect(
        page.getByText('This image is private', { exact: true }),
      ).toBeVisible();
      await page.mouse.move(0, 0);
      await expect(page.getByText('This image is private')).toBeHidden();
    }
  });
});
