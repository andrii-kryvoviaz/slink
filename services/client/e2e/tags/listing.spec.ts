import type { Route } from '@playwright/test';

import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { captureListingRequests } from '../helpers/listingRequests';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { initial } from '../helpers/ssr';
import { tick } from '../helpers/time';
import { LayoutControls } from '../pages/LayoutControls';

test('a completed move does not close a reopened tag dialog', async ({
  api,
  page,
}) => {
  const prefix = `Move${Date.now()}`;
  const parent = await api.content.createTag(`${prefix}Parent`);
  const created = await api.content.postTag({
    name: `${prefix}Child`,
    parentId: parent,
  });
  expect(created.status).toBe(201);
  await page.goto(`/tags?search=${prefix}`);
  const row = page.getByRole('row').filter({ hasText: `${prefix}Child` });
  const open = async () => {
    await row.getByRole('button', { name: 'Tag actions', exact: true }).click();
    await page.getByRole('menuitem', { name: 'Move', exact: true }).click();
  };
  await open();
  const pending = Promise.withResolvers<Route>();
  await page.route('**/api/tags/move', pending.resolve, { times: 1 });
  await page.getByRole('button', { name: 'Move Tag', exact: true }).click();
  const route = await pending.promise;
  const response = await route.fetch();
  expect(response.ok()).toBe(true);
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toBeHidden();
  await open();
  const dialog = page.getByRole('dialog');
  const search = dialog.getByPlaceholder(
    'Search for parent tag... (empty = root)',
  );
  await search.fill(`${prefix}Parent`);
  const refreshed = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname === '/api/tags' &&
      new URL(response.url()).searchParams.has('page'),
  );
  await route.fulfill({ response });
  await (await refreshed).finished();
  await expect(
    dialog.getByRole('button', { name: 'Move Tag', exact: true }),
  ).toBeEnabled();
  await expect(search).toHaveValue(`${prefix}Parent`);
});

test('preserves the selected tag order when a request refreshes the session', async ({
  api,
  page,
}) => {
  const prefix = `Sort${Date.now()}`;
  const names = [`${prefix}Zulu`, `${prefix}Alpha`];
  await api.content.createTag(names[0]);
  await tick(api);
  await api.content.createTag(names[1]);
  await initial(page, `/tags?search=${prefix}`, '/api/tags');

  const rows = page.locator('main tbody tr a[href*="tagIds="]');
  const button = page.getByRole('button', { name: 'Name', exact: true });
  const sort = async (direction: string) => {
    const listed = page.waitForResponse((response) => {
      const url = new URL(response.url());
      return (
        url.pathname === '/api/tags' &&
        url.searchParams.get('orderBy') === 'name' &&
        url.searchParams.get('order') === direction
      );
    });
    await button.click();
    expect((await listed).ok()).toBe(true);
  };
  await sort('asc');
  await expect(rows).toHaveText(names.toReversed());
  await expect(button).toBeFocused();

  await page.route(
    (url) => url.pathname === '/api/tags',
    async (route) => {
      const response = await route.fetch();
      await route.fulfill({
        response,
        headers: { ...response.headers(), 'x-auth-refreshed': '1' },
      });
    },
    { times: 1 },
  );
  const refreshed = page.waitForResponse(
    (response) => new URL(response.url()).pathname === '/tags/__data.json',
  );
  await sort('desc');
  await (await refreshed).finished();
  await expect(rows).toHaveText(names);
});

test('retrying a failed second tag page preserves its search and sort', async ({
  api,
  page,
  layoutControls,
}) => {
  const limits = { page: 2 } as const;
  const timing = { settle: 1000 } as const;
  const prefix = `Page${Date.now()}`;
  const names = [`${prefix}Alpha`, `${prefix}Beta`, `${prefix}Zulu`];
  for (const name of names) await api.content.createTag(name);
  await layoutControls.setSettingCookie(
    'table',
    JSON.stringify({ tags: { pageSize: limits.page } }),
  );
  await page.clock.install();
  const path = '/api/tags';
  await initial(page, `/tags?search=${prefix}`, path);
  const rows = page.locator('main tbody tr a[href*="tagIds="]');
  const sorted = page.waitForResponse(
    (response) =>
      new URL(response.url()).searchParams.get('orderBy') === 'name',
  );
  await page.getByRole('button', { name: 'Name', exact: true }).click();
  await (await sorted).finished();
  await expect(rows).toHaveText(names.slice(0, limits.page));

  const requests = captureListingRequests(page, path);
  await page.route(
    (url) => url.pathname === path && url.searchParams.get('page') === '2',
    (route) => route.fulfill({ status: 503, json: { message: 'Unavailable' } }),
    { times: 1 },
  );
  const failed = page.waitForResponse(
    (response) => new URL(response.url()).pathname === path,
  );
  await page.getByTitle('Next page', { exact: true }).click();
  expect((await failed).status()).toBe(503);
  const retry = page.getByRole('button', { name: 'Retry', exact: true });
  await expect(retry).toBeVisible();
  await page.clock.runFor(timing.settle);
  await expect(rows).toHaveText(names.slice(0, limits.page));
  expect(requests).toHaveLength(1);
  const [first] = requests;
  const params = new URL(first).searchParams;
  expect(params.get('page')).toBe('2');
  expect(params.get('searchTerm')).toBe(prefix);
  expect(params.get('orderBy')).toBe('name');
  expect(params.get('order')).toBe('asc');

  await retry.click();
  await expect(rows).toHaveText(names.slice(limits.page));
  await expect(retry).toBeHidden();
  expect(requests).toEqual([first, first]);
});

test('a failed tree request never presents a child tag as a root', async ({
  api,
  page,
}) => {
  const parent = `Root${Date.now()}`;
  const child = `Child${Date.now()}`;
  const parentId = await api.content.createTag(parent);
  const created = await api.content.postTag({ name: child, parentId });
  expect(created.status).toBe(201);
  await initial(page, '/tags', '/api/tags');
  await expect(page.getByRole('row').filter({ hasText: child })).toBeVisible();

  const roots = (url: URL) =>
    url.pathname === '/api/tags' && url.searchParams.get('rootOnly') === 'true';
  await page.route(
    roots,
    (route) => route.fulfill({ status: 503, json: { message: 'Unavailable' } }),
    { times: 1 },
  );
  await page.getByRole('radio', { name: 'Tree' }).click();
  const retry = page.getByRole('button', { name: 'Retry', exact: true });
  await expect(retry).toBeVisible();
  const nested = page.getByText(child, { exact: true });
  await expect(nested).toHaveCount(0);

  const loaded = page.waitForResponse((response) =>
    roots(new URL(response.url())),
  );
  await retry.click();
  expect((await loaded).ok()).toBe(true);
  await expect(page.getByText(parent, { exact: true })).toBeVisible();
  await expect(nested).toHaveCount(0);
  await expect(retry).toBeHidden();
});

test('makes the last tree search result reachable beyond fifty matches', async ({
  browser,
}) => {
  const account = unique('tree');
  const api = await provisionUser(account);
  const prefix = `Many${Date.now()}`;
  const limits = { page: 50 } as const;
  for (let i = 0; i <= limits.page; i++) {
    await api.content.createTag(`${prefix}${String(i).padStart(2, '0')}`);
  }
  await using context = await signInContext(browser, account);
  const page = await context.newPage();
  const layoutControls = new LayoutControls(page);
  await layoutControls.setSettingCookie(
    'table',
    JSON.stringify({ tags: { pageSize: limits.page } }),
  );
  await layoutControls.setSettingCookie(
    'tags',
    JSON.stringify({ viewMode: 'tree' }),
  );
  await initial(page, `/tags?search=${prefix}`, '/api/tags');
  const matches = page.getByText(new RegExp(`^${prefix}\\d+$`));
  await expect(matches).toHaveCount(limits.page);
  const more = page.getByRole('button', { name: 'Load More' });
  await expect(more).toBeVisible();
  await more.click();
  await expect(matches).toHaveCount(limits.page + 1);
  await expect(
    page.getByText(`${prefix}${limits.page}`, { exact: true }),
  ).toBeVisible();
  await expect(more).toBeHidden();
});

test('whitespace restores root tags after a tree search', async ({
  api,
  page,
  layoutControls,
}) => {
  const parent = `Root${Date.now()}`;
  const child = `Child${Date.now()}`;
  const parentId = await api.content.createTag(parent);
  await api.content.postTag({ name: child, parentId });
  await layoutControls.setSettingCookie(
    'tags',
    JSON.stringify({ viewMode: 'tree' }),
  );
  await initial(page, `/tags?search=${child}`);
  const match = page.getByText(child, { exact: true });
  await expect(match).toBeVisible();
  await page.getByPlaceholder('Search tags...').fill('   ');
  await expect(
    page.getByRole('button', { name: parent, exact: true }),
  ).toBeVisible();
  await expect(match).toBeHidden();
});

test('ignores a late child response after leaving the tree', async ({
  api,
  page,
  layoutControls,
}) => {
  const parent = `Root${Date.now()}`;
  const child = `Child${Date.now()}`;
  const fresh = `New${Date.now()}`;
  const parentId = await api.content.createTag(parent);
  await api.content.postTag({ name: child, parentId });
  await layoutControls.setSettingCookie(
    'tags',
    JSON.stringify({ viewMode: 'tree' }),
  );
  await initial(page, '/tags');
  const held = Promise.withResolvers<Route>();
  await page.route(
    (url) => url.searchParams.get('parentId') === parentId,
    held.resolve,
    { times: 1 },
  );
  const root = page.getByRole('button', { name: parent, exact: true });
  await root.click();
  const route = await held.promise;
  const response = await route.fetch();
  await page.getByRole('radio', { name: 'Table' }).click();
  await expect(page.getByRole('table')).toBeVisible();
  await api.content.postTag({ name: fresh, parentId });
  await page.getByRole('radio', { name: 'Tree' }).click();
  await expect(root).toBeVisible();
  const done = page.waitForResponse(
    (result) => result.request() === route.request(),
  );
  await route.fulfill({ response });
  await (await done).finished();
  await page.evaluate(() => new Promise<number>(requestAnimationFrame));
  await expect(root).toHaveAttribute('aria-expanded', 'false');
  await expect(page.getByText(child, { exact: true })).toBeHidden();
  await root.click();
  await expect(page.getByText(fresh, { exact: true })).toBeVisible();
});

test('renders the default page size when the tags cookie exceeds the limit', async ({
  api,
  page,
  layoutControls,
}) => {
  const name = `Cookie${Date.now()}`;
  const id = await api.content.createTag(name);
  await layoutControls.setSettingCookie(
    'table',
    JSON.stringify({ tags: { pageSize: 101 } }),
  );
  const main = await initial(page, `/tags?search=${name}`);
  expect(main).toContain(`tagIds=${id}`);
  await expect(
    page.getByRole('combobox').filter({ hasText: /Limit\s*10\s*$/ }),
  ).toBeVisible();
});

test('recovers from server rejection with a simulated valid browser search', async ({
  api,
  page,
}) => {
  const name = `Retry${Date.now()}`;
  const id = await api.content.createTag(name);
  await page.route(
    (url) => url.pathname === '/api/tags',
    async (route) => {
      const url = new URL(route.request().url());
      url.searchParams.set('searchTerm', name);
      await route.continue({ url: url.href });
    },
  );
  const retried = page.waitForResponse(
    (response) => new URL(response.url()).pathname === '/api/tags',
  );
  const main = await initial(page, `/tags?search=${name.repeat(20)}`);
  expect(main).not.toContain(`tagIds=${id}`);
  expect((await retried).ok()).toBe(true);
  await expect(page.locator(`main a[href*="tagIds=${id}"]`)).toBeVisible();
});
