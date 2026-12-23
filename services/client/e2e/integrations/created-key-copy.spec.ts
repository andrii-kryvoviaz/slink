import { expect, test } from '../fixtures/auth.fixture';
import { IntegrationsPage } from '../pages/IntegrationsPage';

test.use({
  permissions: ['clipboard-read', 'clipboard-write'],
});

test.describe('Created API key copy', () => {
  test('leaving during creation keeps the durable key and discards its secret dialog', async ({
    hold,
    page,
  }) => {
    const integrations = new IntegrationsPage(page);
    const creation = await hold('**/api/user/api-keys', 'POST', {
      fetched: true,
    });
    await integrations.goto();
    await integrations.openCreateDialog();
    const name = `e2e-leaving-${Date.now()}`;
    await integrations.nameInput.fill(name);
    await integrations.submitButton.click();
    await creation.started;
    await page.keyboard.press('Escape');
    await page.locator('a[href="/history"]').first().click();
    await expect(page).toHaveURL(/\/history/);
    const completed = page.waitForResponse(
      (response) =>
        response.url().endsWith('/api/user/api-keys') &&
        response.request().method() === 'POST',
    );
    creation.release();
    await (await completed).finished();
    await page.goBack();
    await expect(integrations.card(name)).toBeVisible();
    await expect(integrations.createdKeyHeading).toBeHidden();
    await expect(integrations.createdKeyInput).toBeHidden();
  });

  test('a reopened dialog can create a key before the previous creation returns', async ({
    hold,
    page,
  }) => {
    const integrations = new IntegrationsPage(page);
    const name = `e2e-previous-${Date.now()}`;
    const creation = await hold('**/api/user/api-keys', 'POST', {
      fetched: true,
    });
    await integrations.goto();
    await integrations.openCreateDialog();
    await integrations.nameInput.fill(name);
    await integrations.submitButton.click();
    await creation.started;

    await page.keyboard.press('Escape');
    const secret = await integrations.createApiKey(`e2e-next-${Date.now()}`);
    const completed = page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        response.url().endsWith('/api/user/api-keys'),
    );
    creation.release();
    await (await completed).finished();
    await expect(integrations.card(name)).toBeVisible();
    await expect(integrations.createdKeyInput).toHaveValue(secret);
  });

  test('a completed download from a closed dialog cannot close the next key', async ({
    hold,
    page,
  }) => {
    const integrations = new IntegrationsPage(page);
    const download = await hold('**/api/user/sharex-config', 'POST', {
      fetched: true,
    });
    await integrations.goto();
    await integrations.createApiKey(`e2e-first-${Date.now()}`);
    await page.getByRole('button', { name: 'Download ShareX Config' }).click();
    await download.started;
    await integrations.closeCreatedKeyDialog();
    const secret = await integrations.createApiKey(`e2e-next-${Date.now()}`);
    const completed = page.waitForResponse('**/api/user/sharex-config');
    download.release();
    await (await completed).finished();
    await integrations.copyKeyButton.click();
    await expect(integrations.copiedKeyButton).toBeVisible();
    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(
      secret,
    );
    await expect(integrations.createdKeyInput).toHaveValue(secret);
    await expect(integrations.createdKeyHeading).toBeVisible();
  });

  test('owner copies the created key, which stays selected and copied until the 2000ms reset', async ({
    page,
  }) => {
    const integrationsPage = new IntegrationsPage(page);

    await integrationsPage.gotoWithPausedClock(async () => {
      await integrationsPage.goto();
      await integrationsPage.createApiKey(`e2e-copy-${Date.now()}`);
    });

    const rawKey = await integrationsPage.createdKeyInput.inputValue();
    expect(rawKey).toMatch(/^sk_/);

    await integrationsPage.clickUntilOnPausedClock(
      integrationsPage.copyKeyButton,
      integrationsPage.copiedKeyButton,
    );

    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(
      rawKey,
    );
    await expect(integrationsPage.copiedKeyButton).toBeDisabled();
    await expect(integrationsPage.createdKeyInput).toBeFocused();
    await expect
      .poll(() =>
        integrationsPage.createdKeyInput.evaluate((input: HTMLInputElement) => [
          input.selectionStart,
          input.selectionEnd,
        ]),
      )
      .toEqual([0, rawKey.length]);

    await page.clock.runFor(1999);
    await expect(integrationsPage.copiedKeyButton).toBeDisabled();

    await page.clock.runFor(1);
    await expect(integrationsPage.copyKeyButton).toBeEnabled();
    await expect(integrationsPage.createdKeyInput).not.toBeFocused();
  });
});
