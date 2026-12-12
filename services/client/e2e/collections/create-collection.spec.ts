import { expect, test } from '../fixtures/auth.fixture';

test.describe('Create collection', () => {
  test('creates a collection and shows it in the list', async ({
    collectionsPage,
  }) => {
    const name = `E2E Col ${Date.now()}`;

    await collectionsPage.goto();
    await expect(collectionsPage.heading).toBeVisible();

    await collectionsPage.createCollection(name);

    await expect(collectionsPage.createDialog).toBeHidden();
    await expect(
      collectionsPage.page.getByText(name, { exact: false }).first(),
    ).toBeVisible();
  });
});

test.describe('Collection name validation', () => {
  test('shows the name error despite a malformed violation and clears the draft on cancel', async ({
    page,
    collectionsPage,
  }) => {
    const message = 'This name is reserved.';
    await collectionsPage.goto();
    await collectionsPage.openCreateDialog();
    await page.route(
      (url) => url.pathname === '/api/collection',
      (route) =>
        route.fulfill({
          status: 422,
          json: {
            error: { violations: [null, { property: 'name', message }] },
          },
        }),
      { times: 1 },
    );

    await collectionsPage.description.fill('Draft description');
    await collectionsPage.submitName(collectionsPage.nameInput, 'Test', 'POST');

    await expect(
      collectionsPage.fieldError(collectionsPage.nameInput),
    ).toHaveText(message);
    await expect(collectionsPage.createDialog).toBeVisible();
    await collectionsPage.createDialog
      .getByRole('button', { name: 'Cancel' })
      .click();
    await expect(collectionsPage.createDialog).toBeHidden();
    await collectionsPage.openCreateDialog();
    await expect(collectionsPage.nameInput).toHaveValue('');
    await expect(collectionsPage.description).toHaveValue('');
    await expect(
      collectionsPage.fieldError(collectionsPage.nameInput),
    ).toBeHidden();
  });

  test('shows an inline error when a blank name is submitted with Enter', async ({
    collectionsPage,
  }) => {
    await collectionsPage.goto();
    await expect(collectionsPage.heading).toBeVisible();
    await collectionsPage.openCreateDialog();

    await collectionsPage.submitName(collectionsPage.nameInput, '', 'POST');

    await expect(
      collectionsPage.fieldError(collectionsPage.nameInput),
    ).toHaveText('This value should not be blank.');
    await expect(collectionsPage.createDialog).toBeVisible();
  });

  test('shows an inline error when a collection is renamed to blank', async ({
    api,
    collectionsPage,
  }) => {
    const name = `E2E Rename ${Date.now()}`;
    const collectionId = await api.content.createCollection({ name });

    await collectionsPage.goto();
    await expect(collectionsPage.heading).toBeVisible();
    await collectionsPage.setViewMode('table');
    await collectionsPage.openEditDialog(collectionId);

    await collectionsPage.submitName(
      collectionsPage.editNameInput,
      '',
      'PATCH',
    );

    await expect(
      collectionsPage.fieldError(collectionsPage.editNameInput),
    ).toHaveText('Collection name cannot be empty');

    await collectionsPage.page.reload();
    await expect(collectionsPage.rowFor(collectionId)).toContainText(name);
  });
});
