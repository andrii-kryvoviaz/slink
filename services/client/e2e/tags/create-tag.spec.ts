import { expect, test } from '../fixtures/auth.fixture';
import { initial } from '../helpers/ssr';
import { TagsPage } from '../pages/TagsPage';

test.describe('Create tag', () => {
  test('clears a cancelled draft and creates a child under the selected parent', async ({
    page,
    api,
  }) => {
    const tags = new TagsPage(page);
    const parent = `Parent${Date.now()}`;
    const child = `Child${Date.now()}`;
    const id = await api.content.createTag(parent);
    const search = page.getByPlaceholder('Search for parent tag...');
    const select = async () => {
      await search.fill(parent);
      await search.press('ArrowDown');
      const option = page.getByRole('option').filter({ hasText: parent });
      await expect(option).toBeVisible();
      await option.click();
      await expect(search).toHaveValue(parent);
    };

    const main = await initial(page, `/tags?search=${parent}`, '/api/tags');
    expect(main).toContain(`tagIds=${id}`);
    await tags.openCreateDialog();
    await tags.nameInput.fill('Draft');
    await select();
    await page.getByRole('button', { name: 'Cancel' }).click();
    await expect(tags.nameInput).toBeHidden();
    await tags.openCreateDialog();
    await expect(tags.nameInput).toHaveValue('');
    await expect(search).toHaveValue('');
    await select();
    await tags.submitName(child);
    await expect(tags.nameInput).toBeHidden();
    const tree = await api.content.getTagTree();
    expect(tree.find((tag) => tag.id === id)?.children).toContainEqual(
      expect.objectContaining({ name: child }),
    );
  });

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
