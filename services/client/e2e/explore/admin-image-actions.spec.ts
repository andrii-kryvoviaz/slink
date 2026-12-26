import type { Page } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { changes, items } from '../helpers/explore';

const watchMenu = (page: Page) =>
  page.evaluate(() => {
    const seen = new Set<string>();
    const record = () => {
      for (const item of document.querySelectorAll('[role="menuitem"]')) {
        seen.add(item.textContent?.trim() ?? '');
      }
      document.body.dataset.offered = JSON.stringify([...seen]);
    };
    record();
    new MutationObserver(record).observe(document.body, {
      childList: true,
      subtree: true,
      characterData: true,
    });
  });

const offered = async (page: Page): Promise<string[]> =>
  JSON.parse((await page.locator('body').getAttribute('data-offered')) ?? '[]');

test.describe('Explore admin image actions', { tag: '@sc-1720' }, () => {
  test('a failed admin visibility change cannot notify a page after its image action detaches', async ({
    hold,
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const image = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    await expect(explorePage.cardFor(image)).toBeVisible();
    await explorePage.switchViewMode('List');
    await page.route(`**${items}`, (route) => {
      if (route.request().method() !== 'DELETE') return route.fallback();
      return route.fulfill({
        status: 503,
        json: { message: 'Temporary visibility failure' },
      });
    });
    const update = await hold(`**${items}`, 'DELETE');
    const errors = page.locator(
      '[data-sonner-toast]:not([data-removed="true"])',
    );
    const action = page.getByRole('menuitem', { name: 'Make Private' });
    const submit = async () => {
      await explorePage.clickUntil(
        explorePage.rowFor(image).getByLabel('Image actions'),
        action,
      );
      await action.click();
    };
    await submit();
    await update.started;
    await page.keyboard.press('Escape');
    await page.getByRole('link', { name: 'History', exact: true }).click();
    await expect(page).toHaveURL(/\/history$/);
    const failed = page.waitForResponse(
      (response) =>
        changes(response.request(), 'DELETE') && response.status() === 503,
    );
    update.release();
    await (await failed).finished();
    await page.evaluate(() => new Promise<number>(requestAnimationFrame));
    expect(await errors.count()).toBe(0);

    await page.goBack();
    await expect(explorePage.rowFor(image)).toBeVisible();
    expect(await errors.count()).toBe(0);
    await submit();
    await expect(errors).toHaveCount(1);
  });

  test('an admin can retry deleting an image from the same confirmation', async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const [image, sibling] = await Promise.all([
      owner.content.uploadImage({ isPublic: true }),
      owner.content.uploadImage({ isPublic: true }),
    ]);
    const { displayName } = (await owner.users.getMe()).data;
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    await expect(explorePage.cardFor(image)).toBeVisible();
    await explorePage.switchViewMode('List');
    const row = explorePage.rowFor(image);
    const remove = page.getByRole('menuitem', { name: 'Delete', exact: true });
    await explorePage.clickUntil(row.getByLabel('Image actions'), remove);
    await remove.click();
    const confirm = page.getByRole('button', {
      name: 'Delete Image',
      exact: true,
    });

    const endpoint = `**/api/admin/image/${image}`;
    await page.route(
      endpoint,
      (route) =>
        route.fulfill({
          status: 503,
          json: { message: 'Temporary deletion failure' },
        }),
      { times: 1 },
    );
    const failed = page.waitForResponse(endpoint);
    await confirm.click();
    expect((await failed).status()).toBe(503);
    await expect(row).toBeVisible();
    expect((await owner.content.getImage(image)).status).toBe(200);
    await expect(confirm).toBeEnabled();

    const retry = page.waitForResponse(endpoint);
    await confirm.click();
    expect((await retry).ok()).toBe(true);
    await expect(row).toBeHidden();
    await expect(confirm).toBeHidden();
    expect(await owner.content.listHistoryIds()).not.toContain(image);

    const remaining = explorePage.rowFor(sibling);
    await explorePage.clickUntil(remaining.getByLabel('Image actions'), remove);
    await expect(confirm).toBeHidden();
  });

  test('a live description update keeps the delete confirmation and its choice', async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const image = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    const stream = page.waitForResponse((response) => {
      const url = new URL(response.url());
      return (
        url.pathname === '/sse' &&
        url.searchParams.get('topic') === 'public-feed'
      );
    });
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    expect((await stream).status()).toBe(200);
    await expect(explorePage.cardFor(image)).toBeVisible();
    await explorePage.switchViewMode('List');
    const row = explorePage.rowFor(image);
    const remove = page.getByRole('menuitem', { name: 'Delete', exact: true });
    await explorePage.clickUntil(row.getByLabel('Image actions'), remove);
    await remove.click();
    const confirm = page.getByRole('button', {
      name: 'Delete Image',
      exact: true,
    });
    const erase = page
      .locator('label', { hasText: 'Remove from storage' })
      .getByRole('switch');
    await expect(erase).toHaveAttribute('aria-checked', 'true');
    await erase.click();
    await expect(erase).toHaveAttribute('aria-checked', 'false');

    const description = `Changed elsewhere ${Date.now()}`;
    await owner.content.updateImage(image, { description });
    await expect(row).toContainText(description);

    await expect(confirm).toBeVisible();
    await expect(erase).toHaveAttribute('aria-checked', 'false');
    const deleted = page.waitForRequest(
      (request) =>
        request.method() === 'DELETE' &&
        new URL(request.url()).pathname === `/api/admin/image/${image}`,
    );
    await confirm.click();
    expect((await deleted).postDataJSON()).toEqual({ preserveOnDisk: true });
    await expect(row).toBeHidden();
  });

  test('an admin makes an image private that its owner made private already', async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: true });
    const { displayName } = (await owner.users.getMe()).data;
    await page.route(
      (url) => url.pathname === '/sse',
      (route) => route.abort(),
    );
    await page.goto(
      `/explore?search=${encodeURIComponent(displayName)}&searchBy=user`,
    );
    await expect(explorePage.cardFor(imageId)).toBeVisible();
    await explorePage.switchViewMode('List');
    const row = explorePage.rowFor(imageId);
    const makePrivate = page.getByRole('menuitem', { name: 'Make Private' });
    await explorePage.clickUntil(row.getByLabel('Image actions'), makePrivate);

    await owner.content.setMediaVisibility([imageId], false);
    const answered = page.waitForResponse((response) =>
      changes(response.request(), 'DELETE'),
    );
    await makePrivate.click();
    expect((await answered).status()).toBe(200);

    await expect(row).toHaveCount(0);
    await expect(page.getByText(/^Failed to update visibility/)).toHaveCount(0);
  });

  test('an admin makes another user image private', async ({
    page,
    explorePage,
    actor,
  }) => {
    const owner = await actor('owner');
    const imageId = await owner.content.uploadImage({ isPublic: false });
    await owner.content.setMediaVisibility([imageId], true);
    const { displayName } = (await owner.users.getMe()).data;

    await page.goto(`/explore?search=${displayName}&searchBy=user`);
    await expect(explorePage.cardFor(imageId)).toBeVisible();
    await explorePage.switchViewMode('List');

    const row = explorePage.rowFor(imageId);
    const makePrivate = page.getByRole('menuitem', { name: 'Make Private' });
    await explorePage.clickUntil(row.getByLabel('Image actions'), makePrivate);

    const removed = page.waitForResponse((response) =>
      changes(response.request(), 'DELETE'),
    );
    await watchMenu(page);
    await makePrivate.click();

    const response = await removed;
    expect(response.ok()).toBe(true);
    expect(response.request().postDataJSON()).toEqual({
      resourceIds: [imageId],
    });
    await expect(row).toHaveCount(0);
    expect(await offered(page)).toEqual(['Make Private', 'Delete']);

    const { data } = await owner.content.getImage(imageId);
    expect(data).toMatchObject({ data: { isPublic: false } });
  });
});
