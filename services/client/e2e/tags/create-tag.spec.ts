import { expect, test } from '../fixtures/auth.fixture';
import { TagsPage } from '../pages/TagsPage';

test.describe('Create tag validation', () => {
  test('shows an inline error for a name with a slash', async ({ page }) => {
    const tagsPage = new TagsPage(page);
    const value = `e2e/${Date.now()}`;

    await tagsPage.goto();
    await tagsPage.openCreateDialog();
    await tagsPage.submitName(value);

    await expect(tagsPage.nameError()).toHaveText(
      'Tag name cannot contain a slash',
    );
    await expect(tagsPage.nameInput).toHaveValue(value);
    await expect(tagsPage.toastMessages()).toHaveCount(0);
  });
});
