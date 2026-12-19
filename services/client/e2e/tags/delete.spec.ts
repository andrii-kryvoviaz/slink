import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';
import { signInContext } from '../helpers/session';
import { initial } from '../helpers/ssr';
import { LayoutControls } from '../pages/LayoutControls';

test('deleting a child that left the tree search refreshes its parent', async ({
  browser,
}) => {
  const account = unique('owner');
  const owner = await provisionUser(account);
  const parent = `Root${Date.now()}`;
  const child = `Child${Date.now()}`;
  const parentId = await owner.content.createTag(parent);
  const created = await owner.content.postTag({ name: child, parentId });
  expect(created.status).toBe(201);
  await using context = await signInContext(browser, account);
  const page = await context.newPage();
  await new LayoutControls(page).setSettingCookie(
    'tags',
    JSON.stringify({ viewMode: 'tree' }),
  );
  await initial(page, `/tags?search=${child}`);
  const nested = page.getByText(child, { exact: true });
  await expect(nested).toBeVisible();

  const root = page.getByRole('button', { name: parent, exact: true });
  await page.getByPlaceholder('Search tags...').fill('');
  await expect(root).toBeVisible();
  await expect(nested).toBeHidden();
  await root.click();
  await expect(nested).toBeVisible();

  const actions = page.getByRole('button', {
    name: 'Tag actions',
    exact: true,
  });
  const row = page
    .locator('div', { has: nested })
    .filter({ has: actions })
    .last();
  await row.getByRole('button', { name: 'Tag actions', exact: true }).click();
  await page.getByRole('menuitem', { name: 'Delete', exact: true }).click();
  await page.getByRole('button', { name: 'Delete', exact: true }).click();

  await expect(nested).toHaveCount(0);
  await expect(page.getByText(parent, { exact: true })).toBeVisible();
  await expect(root).toHaveCount(0);
});
