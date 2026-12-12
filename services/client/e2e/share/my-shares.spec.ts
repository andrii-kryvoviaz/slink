import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { initial } from '../helpers/ssr';
import { LayoutControls } from '../pages/LayoutControls';
import { SharesPage } from '../pages/SharesPage';

const limits = { page: 2, total: 3, size: 10 } as const;
const timing = { expires: 3 * 60 * 60 * 1000 } as const;

test.describe('My shares management', () => {
  for (const change of ['paging', 'removal'] as const) {
    test(`unpublishes the displayed link after ${change}`, async ({
      browser,
    }) => {
      const owner = unique('links');
      const api = await provisionUser(owner);
      const links = new Map<string, string>();
      for (let i = 0; i < limits.total; i++) {
        const id = await api.content.uploadImage({ isPublic: false });
        const { shareId } = await api.shares.publishImageShare(id);
        links.set(`/info/${id}`, shareId);
      }

      await using context = await signInContext(browser, owner);
      const page = await context.newPage();
      const shares = new SharesPage(page);
      const pageSize = change === 'paging' ? limits.page : limits.total;
      await new LayoutControls(page).setSettingCookie(
        'table',
        JSON.stringify({ shares: { pageSize } }),
      );
      await initial(page, '/shares');
      const rows = page.locator('main tbody tr');
      await expect(rows).toHaveCount(pageSize);
      if (change === 'paging') {
        await page.getByTitle('Next page').click();
        await expect(page.getByLabel('Current page 2')).toBeVisible();
        await expect(rows).toHaveCount(1);
      } else {
        await shares.unpublishRow(rows.first());
        await expect(rows).toHaveCount(limits.total - 1);
        await expect(shares.actionsPopover).toHaveCount(0);
      }

      const row = rows.nth(change === 'paging' ? 0 : 1);
      const href = await row
        .locator('a[href^="/info/"]')
        .first()
        .getAttribute('href');
      const target = links.get(href ?? '');
      expect(target).toBeTruthy();
      const sent = page.waitForRequest((request) =>
        request.url().endsWith('/unpublish'),
      );
      await shares.unpublishRow(row);
      expect(new URL((await sent).url()).pathname).toBe(
        `/api/share/${target}/unpublish`,
      );
      if (change === 'paging') {
        await expect(rows).toHaveCount(limits.page);
      }
    });
  }

  test('shows updated expiration and password after returning to a share page', async ({
    browser,
  }) => {
    const owner = unique('links');
    const api = await provisionUser(owner);
    const links = new Map<string, string>();
    for (let i = 0; i < limits.total; i++) {
      const id = await api.content.uploadImage({ isPublic: false });
      const { shareId } = await api.shares.publishImageShare(id);
      links.set(`/info/${id}`, shareId);
    }

    await using context = await signInContext(browser, owner);
    const page = await context.newPage();
    const shares = new SharesPage(page);
    await new LayoutControls(page).setSettingCookie(
      'table',
      JSON.stringify({ shares: { pageSize: limits.page } }),
    );
    await initial(page, '/shares');
    const rows = page.locator('main tbody tr');
    await expect(rows).toHaveCount(limits.page);
    const href = await rows
      .first()
      .locator('a[href^="/info/"]')
      .first()
      .getAttribute('href');
    const id = links.get(href ?? '');
    if (!id) throw new Error('Expected a published image share');
    const row = rows.filter({ has: page.locator(`a[href="${href}"]`) });
    const actions = shares.actionsTriggerFor(row);
    const popover = shares.actionsPopover;
    await actions.click();
    await expect(
      popover.getByRole('button', { name: 'Expiration Not set' }),
    ).toBeVisible();
    await expect(
      popover.getByRole('button', {
        name: 'Password Require a password to view',
      }),
    ).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(popover).toBeHidden();

    await page.getByTitle('Next page').click();
    await expect(row).toHaveCount(0);
    const expiry = new Date((await api.serverTime()) + timing.expires);
    await api.shares.setShareExpiration(id, expiry.toISOString());
    await api.shares.setSharePassword(id, 'Updated password');
    await page.getByTitle('Previous page').click();
    await expect(await shares.expiresCell(row)).toHaveText(/^\s*\d+h\s*$/);

    await actions.click();
    await expect(
      popover.getByRole('button', { name: /^Expiration Expires / }),
    ).toBeVisible();
    await expect(
      popover.getByRole('button', { name: 'Password Protected' }),
    ).toBeVisible();
  });

  test('unpublishes a share and removes its row', async ({
    api,
    page,
    sharesPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    await api.shares.publishImageShare(imageId);

    const main = await initial(page, '/shares', '/api/shares');
    expect(main).toContain(`href="/info/${imageId}"`);
    await expect(sharesPage.heading).toBeVisible();

    const row = sharesPage.rowForImage(imageId);
    await expect(row).toHaveCount(1);

    await sharesPage.unpublishRow(row);

    await expect(row).toHaveCount(0, { timeout: 15000 });
  });

  test('updates the displayed total after unpublishing from a partial last page', async ({
    browser,
  }) => {
    const owner = unique('last-links');
    const api = await provisionUser(owner);
    const pageSize = limits.size;
    for (let i = 0; i < pageSize + 2; i++) {
      const id = await api.content.uploadImage({ isPublic: false });
      await api.shares.publishImageShare(id);
    }

    await using context = await signInContext(browser, owner);
    const page = await context.newPage();
    const shares = new SharesPage(page);
    await new LayoutControls(page).setSettingCookie(
      'table',
      JSON.stringify({ shares: { pageSize } }),
    );
    await initial(page, '/shares');
    await page.getByTitle('Next page').click();
    const pager = page.getByTitle('Previous page');
    const summary = page.locator('[data-slot="hover-card-content"]');
    const rows = page.locator('main tbody tr');
    await expect(rows).toHaveCount(2);
    await page.mouse.move(0, 0);
    await pager.hover();
    await expect(summary).toContainText(`of ${pageSize + 2} items`);
    await shares.unpublishRow(rows.first());
    await expect(rows).toHaveCount(1);
    await expect(shares.actionsPopover).toHaveCount(0);
    await pager.hover();
    await expect(summary).toContainText(`of ${pageSize + 1} items`);
  });
});
