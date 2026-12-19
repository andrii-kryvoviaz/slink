import { expect, test } from '@e2e/fixtures/auth.fixture';
import { type Route, errors } from '@playwright/test';

const limits = { images: 2 } as const;
const timing = { feedback: 1500 } as const;

for (const target of ['same image', 'different image']) {
  const index = target === 'same image' ? 0 : 1;
  test(`a completed batch preserves a newer selection of the ${target}`, async ({
    api,
    page,
    historyPage,
  }) => {
    for (let index = 0; index < limits.images; index++)
      await api.content.uploadImage({ isPublic: false });
    await historyPage.useGridView();
    await historyPage.goto();
    await historyPage.selectImages(1);
    const pending = Promise.withResolvers<Route>();
    await page.route('**/api/images/batch', pending.resolve, { times: 1 });
    await historyPage.actionBar
      .getByRole('button', { name: 'Visibility', exact: true })
      .last()
      .click();
    await page
      .getByRole('button', { name: 'Make Public', exact: true })
      .click();
    const route = await pending.promise;
    const response = await route.fetch();
    expect(response.ok()).toBe(true);
    await page.keyboard.press('Escape');
    await historyPage.actionBar
      .getByRole('button', { name: 'Cancel', exact: true })
      .click();
    await historyPage.gridCards
      .nth(index)
      .getByRole('button', { name: 'Select image', exact: true })
      .click();
    const active = historyPage.gridCards
      .nth(index)
      .getByRole('button', { name: 'Deselect image', exact: true });
    await expect(active).toBeVisible();
    await route.fulfill({ response });
    await expect(
      historyPage.actionBar
        .getByRole('button', { name: 'Visibility', exact: true })
        .last(),
    ).toBeEnabled();
    await expect(active).toBeVisible();
    await expect(
      historyPage.actionBar.getByText('1 selected', { exact: true }),
    ).toBeVisible();
  });
}

test('returning to History gives a pending batch a fresh selection scope', async ({
  api,
  page,
  historyPage,
}) => {
  const [first, second] = await Promise.all([
    api.content.uploadImage({ isPublic: false }),
    api.content.uploadImage({ isPublic: false }),
  ]);
  await historyPage.useGridView();
  await historyPage.goto();
  await historyPage
    .cardFor(first)
    .getByRole('button', { name: 'Select image', exact: true })
    .click();

  const started = Promise.withResolvers<void>();
  const release = Promise.withResolvers<void>();
  const endpoint = '**/api/images/batch';
  await page.route(
    endpoint,
    async (route) => {
      started.resolve();
      await release.promise;
      await route.continue();
    },
    { times: 1 },
  );

  try {
    await historyPage.actionBar
      .getByRole('button', { name: 'Visibility', exact: true })
      .last()
      .click();
    await page
      .getByRole('button', { name: 'Make Public', exact: true })
      .click();
    await started.promise;

    const document = await page.evaluate(() => performance.timeOrigin);
    await page.locator('a[href="/collections"]:visible').first().click();
    await expect(page).toHaveURL(/\/collections$/);
    await expect(historyPage.heading).toBeHidden();
    await page.locator('a[href="/history"]:visible').first().click();
    await expect(historyPage.heading).toBeVisible();
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(document);
    await expect(historyPage.actionBar).toBeHidden();

    const card = historyPage.cardFor(second);
    await card
      .getByRole('button', { name: 'Select image', exact: true })
      .click();
    const selected = card.getByRole('button', {
      name: 'Deselect image',
      exact: true,
    });
    const completed = page.waitForResponse(endpoint);
    release.resolve();
    const response = await completed;
    expect(response.ok()).toBe(true);
    await response.finished();
    await expect.poll(() => api.content.getImageVisibility(first)).toBe(true);
    await historyPage.cardFor(first).getByRole('status').hover();
    await expect(
      page.getByText('This image is publicly visible', { exact: true }),
    ).toBeVisible();
    await expect(selected).toBeVisible();

    const feedback = page.getByText('Successfully updated 1 image', {
      exact: true,
    });
    expect(await feedback.count()).toBe(0);
    await historyPage.setVisibility('public');
    await expect(selected).toBeHidden();
    await expect(feedback).toHaveCount(1);
    await expect.poll(() => api.content.getImageVisibility(second)).toBe(true);
  } finally {
    release.resolve();
  }
});

const failures = {
  PATCH: 'Failed to update visibility. Please try again later.',
  DELETE: 'Failed to delete images. Please try again later.',
} satisfies Record<'PATCH' | 'DELETE', string>;

for (const [method, message] of Object.entries(failures)) {
  test(`a failed History ${method} batch can be retried from its open confirmation`, async ({
    api,
    page,
    historyPage,
  }) => {
    const image = await api.content.uploadImage({ isPublic: false });
    await historyPage.useGridView();
    await historyPage.goto();
    const card = historyPage.cardFor(image);
    await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
    await card
      .getByRole('button', { name: 'Select image', exact: true })
      .click();

    const deleting = method === 'DELETE';
    const endpoint = deleting
      ? '**/api/images/batch-delete'
      : '**/api/images/batch';
    const storage = page.getByRole('switch', { name: /Remove from storage/ });
    if (deleting) {
      await historyPage.deleteButton.click();
      await expect(storage).toBeChecked();
      await storage.click();
      await expect(storage).not.toBeChecked();
    } else {
      await historyPage.actionBar
        .getByRole('button', { name: 'Visibility', exact: true })
        .last()
        .click();
    }
    const confirm = deleting
      ? page.getByRole('button', { name: 'Delete Image', exact: true })
      : page.getByRole('button', { name: 'Make Public', exact: true });

    await page.route(
      endpoint,
      (route) =>
        route.fulfill({ status: 500, json: { message: 'Test batch failure' } }),
      { times: 1 },
    );
    await confirm.click();
    await expect(page.getByText(message, { exact: true })).toBeVisible();
    await expect(confirm).toBeVisible();
    await expect(confirm).toBeEnabled();
    await expect(
      card.getByRole('button', { name: 'Deselect image', exact: true }),
    ).toBeVisible();
    if (deleting) await expect(storage).not.toBeChecked();

    await confirm.click();
    await expect(confirm).toBeHidden();
    await expect(historyPage.actionBar).toBeHidden();
    if (deleting) {
      await expect(card).toBeHidden();
      expect(await api.content.listHistoryIds()).not.toContain(image);
    } else {
      expect(await api.content.getImageVisibility(image)).toBe(true);
    }
  });
}

for (const method of Object.keys(failures)) {
  test(`a History ${method} batch keeps only failed images selected for retry`, async ({
    api,
    page,
    historyPage,
  }) => {
    const [first, second] = await Promise.all([
      api.content.uploadImage({ isPublic: false }),
      api.content.uploadImage({ isPublic: false }),
    ]);
    await historyPage.useGridView();
    await historyPage.goto();
    await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
    const cards = [historyPage.cardFor(first), historyPage.cardFor(second)];
    for (const card of cards) {
      await card
        .getByRole('button', { name: 'Select image', exact: true })
        .click();
    }

    const deleting = method === 'DELETE';
    const endpoint = deleting
      ? '**/api/images/batch-delete'
      : '**/api/images/batch';
    const processed = deleting ? 'deleted' : 'processed';
    const failed = (id: string) => ({ id, reason: 'Retry this image' });
    if (deleting) {
      await historyPage.deleteButton.click();
    } else {
      await historyPage.actionBar
        .getByRole('button', { name: 'Visibility', exact: true })
        .last()
        .click();
    }
    const button = (count: number) =>
      page.getByRole('button', {
        name: deleting
          ? count === 1
            ? 'Delete Image'
            : 'Delete Images'
          : 'Make Public',
        exact: true,
      });

    await page.route(
      endpoint,
      (route) =>
        route.fulfill({
          json: { [processed]: [], failed: [failed(first), failed(second)] },
        }),
      { times: 1 },
    );
    await button(2).click();
    const error = deleting ? 'Failed to delete' : 'Failed to update';
    await expect(
      page.getByText(deleting ? `${error} 2` : `${error} 2 images`, {
        exact: true,
      }),
    ).toBeVisible();
    await expect(
      historyPage.actionBar.getByText('2 selected', { exact: true }),
    ).toBeVisible();
    await expect(button(2)).toBeEnabled();

    await page.route(
      endpoint,
      async (route) => {
        const request = route.request().postDataJSON();
        const response = await route.fetch({
          postData: JSON.stringify({ ...request, imageIds: [first] }),
        });
        const result = await response.json();
        await route.fulfill({
          response,
          json: { ...result, failed: [failed(second)] },
        });
      },
      { times: 1 },
    );
    await button(2).click();
    await expect(
      historyPage.actionBar.getByText('1 selected', { exact: true }),
    ).toBeVisible();
    await expect(
      cards[1].getByRole('button', { name: 'Deselect image', exact: true }),
    ).toBeVisible();
    if (deleting) {
      await expect(cards[0]).toBeHidden();
    } else {
      await expect(
        cards[0].getByRole('button', { name: 'Select image', exact: true }),
      ).toBeVisible();
      expect(await api.content.getImageVisibility(first)).toBe(true);
    }

    const retry = page.waitForRequest(
      (request) =>
        request.method() === method &&
        new URL(request.url()).pathname === endpoint.slice(2),
    );
    await expect(button(1)).toBeEnabled();
    await button(1).press('Enter');
    expect((await retry).postDataJSON()).toMatchObject({ imageIds: [second] });
    await expect(button(1)).toBeHidden();
    await expect(historyPage.actionBar).toBeHidden();
    if (deleting) {
      await expect(cards[1]).toBeHidden();
      const ids = await api.content.listHistoryIds();
      expect(ids).not.toContain(first);
      expect(ids).not.toContain(second);
    } else {
      expect(await api.content.getImageVisibility(second)).toBe(true);
    }
  });
}

for (const [method, message] of Object.entries(failures)) {
  test(`leaving History keeps a failed ${method} batch silent`, async ({
    api,
    page,
    historyPage,
  }) => {
    const image = await api.content.uploadImage({ isPublic: false });
    await historyPage.useGridView();
    await historyPage.goto();
    const select = historyPage
      .cardFor(image)
      .getByRole('button', { name: 'Select image', exact: true });
    const run = async () => {
      await select.click();
      if (method === 'DELETE') {
        await historyPage.deleteButton.click();
        await historyPage.confirmDeleteButton(1).click();
      } else {
        await historyPage.actionBar
          .getByRole('button', { name: 'Visibility', exact: true })
          .last()
          .click();
        await page
          .getByRole('button', { name: 'Make Public', exact: true })
          .click();
      }
    };

    const pending = Promise.withResolvers<Route>();
    const endpoint =
      method === 'DELETE'
        ? '**/api/images/batch-delete'
        : '**/api/images/batch';
    await page.route(endpoint, pending.resolve, { times: 1 });
    await run();
    const route = await pending.promise;
    expect(route.request().method()).toBe(method);

    const feedback = page.getByText(message, { exact: true });
    const document = await page.evaluate(() => performance.timeOrigin);
    await page.locator('a[href="/collections"]:visible').first().click();
    await expect(page).toHaveURL(/\/collections$/);
    await expect(historyPage.heading).toBeHidden();
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(document);

    const appeared = feedback
      .waitFor({ state: 'visible', timeout: timing.feedback })
      .then(
        () => true,
        (error: unknown) => {
          if (error instanceof errors.TimeoutError) return false;
          throw error;
        },
      );
    const failure = { status: 500, json: { message: 'Test batch failure' } };
    await route.fulfill(failure);
    expect(await appeared).toBe(false);

    await page.locator('a[href="/history"]:visible').first().click();
    await expect(historyPage.heading).toBeVisible();
    await page.route(endpoint, (retry) => retry.fulfill(failure), { times: 1 });
    await run();
    await expect(feedback).toBeVisible();
  });
}
