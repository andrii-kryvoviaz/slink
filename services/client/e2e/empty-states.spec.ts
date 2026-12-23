import { expect, test } from './fixtures/auth.fixture';
import { unique } from './helpers/accounts';
import { provisionUser } from './helpers/provisioning';
import { CollectionsPage } from './pages/CollectionsPage';

test.describe('First-run empty states', () => {
  const cases = [
    { path: '/history', title: 'No uploads yet' },
    { path: '/collections', title: 'No collections yet' },
    { path: '/bookmarks', title: 'No bookmarks yet' },
    { path: '/shares', title: 'No shares yet' },
  ];

  for (const { path, title } of cases) {
    test(`shows "${title}" for a fresh user at ${path}`, async ({ signIn }) => {
      const user = unique('empty');
      await provisionUser(user);
      const page = await signIn(user);
      await page.goto(path);

      const heading = page.getByRole('heading', { name: title });
      await expect(heading).toBeVisible();
      if (path === CollectionsPage.URL) {
        const collections = new CollectionsPage(page);
        const name = 'First collection';
        await collections.openCreateDialog(
          page.getByRole('button', { name: 'New collection' }),
        );
        await collections.submitName(collections.nameInput, name, 'POST');
        await expect(collections.createDialog).toBeHidden();
        await expect(heading).toBeHidden();
        await expect(page.getByText(name, { exact: true })).toBeVisible();
      }
    });
  }
});
