import { expect, test } from '@e2e/fixtures/auth.fixture';
import { initial } from '@e2e/helpers/ssr';
import { TagsPage } from '@e2e/pages/TagsPage';

test.describe('Create tag', () => {
  test('submits a reopened tag dialog while the previous creation is pending', async ({
    page,
  }) => {
    const tags = new TagsPage(page);
    const first = `First${Date.now()}`;
    const second = `Second${Date.now()}`;
    const releases = new Map<string, () => void>();
    await page.route(
      (url) => url.pathname === '/api/tags',
      async (route) => {
        if (route.request().method() !== 'POST') return route.continue();
        const { name }: { name: string } = route.request().postDataJSON();
        const response = await route.fetch();
        await new Promise<void>((resolve) => releases.set(name, resolve));
        await route.fulfill({ response });
      },
    );
    try {
      await tags.goto();
      await tags.openCreateDialog();
      await tags.nameInput.fill(first);
      await tags.nameInput.press('Enter');
      await expect.poll(() => releases.has(first)).toBe(true);
      await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Close', exact: true })
        .click();
      await expect(tags.nameInput).toBeHidden();
      await tags.openCreateDialog();
      await expect(tags.nameInput).toHaveValue('');
      await tags.nameInput.fill(second);
      await expect(
        page.getByRole('dialog').locator('button[type="submit"]'),
      ).toBeEnabled();
      await tags.nameInput.press('Enter');
      await expect.poll(() => releases.has(second)).toBe(true);
      const stale = page.waitForResponse(
        (response) =>
          response.request().method() === 'POST' &&
          response.request().postDataJSON().name === first,
      );
      releases.get(first)?.();
      await stale;
      await expect(tags.nameInput).toBeVisible();
      await expect(tags.nameInput).toHaveValue(second);
      releases.get(second)?.();
      await expect(tags.nameInput).toBeHidden();
      await tags.openCreateDialog();
      await expect(tags.nameInput).toHaveValue('');
    } finally {
      for (const release of releases.values()) release();
    }
  });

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
