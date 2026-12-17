import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { beforeMount, stripSsrComments } from '../helpers/ssr';
import { HistoryPage } from '../pages/HistoryPage';
import { LayoutControls } from '../pages/LayoutControls';

const limits = { default: 12, cookie: 96 } as const;

function ssrPageSize(html: string): string | null {
  const stripped = stripSsrComments(html);
  const match = stripped.match(
    /<button\b[^>]*>(?:(?!<\/button>)[\s\S])*?Limit\s*(\d+)/,
  );
  return match ? match[1] : null;
}

test.describe('History table cookie defaults', () => {
  test('repairs invalid values without losing valid column or table overrides', async ({
    page,
    historyPage,
    layoutControls,
    api,
  }) => {
    await api.content.uploadImage();
    await layoutControls.setSettingCookie(
      'table',
      JSON.stringify({
        history: {
          pageSize: -1,
          columnVisibility: { size: false, views: 'false', custom: false },
        },
        users: { pageSize: limits.cookie },
      }),
    );

    const html = await (await page.request.get(HistoryPage.URL)).text();
    expect(ssrPageSize(html)).toBe(String(limits.default));
    await historyPage.goto();
    await expect(historyPage.pageSizeButton(limits.default)).toBeVisible();
    await historyPage.columnsSelect.click();
    await page.getByRole('option', { name: 'Dimensions', exact: true }).click();
    await page.keyboard.press('Escape');

    await expect
      .poll(async () => {
        const cookie = await layoutControls.readSettingCookie('table');
        return cookie ? JSON.parse(cookie) : null;
      })
      .toMatchObject({
        history: {
          pageSize: limits.default,
          columnVisibility: {
            size: false,
            views: true,
            dimensions: false,
            custom: false,
          },
        },
        users: { pageSize: limits.cookie },
      });
  });

  test('concurrent History renders isolate each account’s images and table settings', async ({
    browser,
  }) => {
    const sessions = await Promise.all(
      [limits.default, limits.cookie].map(async (size) => {
        const account = unique('history-render');
        const api = await provisionUser(account);
        const image = await api.content.uploadImage({ isPublic: false });
        const context = await signInContext(browser, account);
        return { context, image, size };
      }),
    );
    try {
      await Promise.all(
        sessions.map(async ({ context, image, size }) => {
          const page = await context.newPage();
          const history = new HistoryPage(page);
          await history.useTableView();
          await new LayoutControls(page).setSettingCookie(
            'table',
            JSON.stringify({ history: { pageSize: size } }),
          );
          const check = async () => {
            await expect(history.tableRowFor(image)).toBeVisible();
            await expect(history.pageSizeButton(size)).toBeVisible();
            for (const other of sessions) {
              if (other.image !== image)
                await expect(history.tableRowFor(other.image)).toHaveCount(0);
            }
          };
          await beforeMount(page, HistoryPage.URL, check);
          await check();
        }),
      );
    } finally {
      await Promise.all(sessions.map(({ context }) => context.close()));
    }
  });

  test('a settings.table cookie on one request does not change the next request default', async ({
    page,
    historyPage,
    layoutControls,
  }) => {
    await layoutControls.setSettingCookie(
      'table',
      JSON.stringify({ history: { pageSize: limits.cookie } }),
    );

    const cookieHtml = await (await page.request.get(HistoryPage.URL)).text();
    expect(ssrPageSize(cookieHtml)).toBe(String(limits.cookie));

    await page.goto(HistoryPage.URL);
    await expect(historyPage.pageSizeButton(limits.cookie)).toBeVisible();

    await page.context().clearCookies({ name: 'settings.table' });

    const defaultHtml = await (await page.request.get(HistoryPage.URL)).text();
    expect(ssrPageSize(defaultHtml)).toBe(String(limits.default));

    await page.goto(HistoryPage.URL);
    await expect(historyPage.pageSizeButton(limits.default)).toBeVisible();
  });
});
