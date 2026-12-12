import { expect, test } from '../fixtures/auth.fixture';

test.describe('Image info page actions', () => {
  test('shows only the current image bookmarkers after same-document navigation', async ({
    api,
    actor,
    page,
    imageInfoPage,
  }) => {
    const first = await api.content.uploadImage({ isPublic: true });
    const next = await api.content.uploadImage({ isPublic: true });
    const previous = await actor('saved');
    const current = [await actor('later'), await actor('extra')];
    await previous.content.bookmarkImage(first);
    for (const person of current) await person.content.bookmarkImage(next);
    const name = (await previous.users.getMe()).data.displayName;
    const names = await Promise.all(
      current.map(
        async (person) => (await person.users.getMe()).data.displayName,
      ),
    );

    await imageInfoPage.goto(first);
    await page.locator('#svelte-announcer').waitFor({ state: 'attached' });
    const old = page.getByRole('button', { name: /^Bookmarked By 1 person/i });
    await old.click();
    await expect(page.getByText(name, { exact: true })).toBeVisible();
    const release = Promise.withResolvers<void>();
    await page.route(
      (url) => url.pathname === `/api/image/${next}/bookmarkers`,
      async (route) => {
        await release.promise;
        await route.continue();
      },
      { times: 1 },
    );

    try {
      const origin = await page.evaluate((id) => {
        const link = document.createElement('a');
        link.href = `/info/${id}`;
        document.body.append(link);
        link.click();
        link.remove();
        return performance.timeOrigin;
      }, next);
      await expect(page).toHaveURL(`/info/${next}`);
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
      await expect(page.getByText(name, { exact: true })).toBeHidden();
      await expect(old).toBeHidden();
    } finally {
      release.resolve();
    }

    const summary = page.getByRole('button', {
      name: /^Bookmarked By 2 people/i,
    });
    await expect(summary).toBeVisible();
    if ((await summary.getAttribute('aria-expanded')) === 'false') {
      await summary.click();
    }
    for (const person of names) {
      await expect(page.getByText(person, { exact: true })).toBeVisible();
    }
    await expect(page.getByText(name, { exact: true })).toBeHidden();
  });

  test('published links and retries follow the current image during navigation', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const first = await api.content.uploadImage({ isPublic: false });
    const next = await api.content.uploadImage({ isPublic: false });
    await api.shares.publishImageShare(first);
    await api.shares.publishImageShare(next);
    const links = page.getByRole('heading', { name: 'Published Links' });
    await imageInfoPage.goto(first);
    await expect(links).toBeVisible();

    await page.route(
      (url) =>
        url.pathname === '/api/shares' &&
        url.searchParams.get('shareableId') === next,
      (route) => route.fulfill({ status: 503, json: {} }),
      { times: 1 },
    );
    const origin = await page.evaluate((id) => {
      const link = document.createElement('a');
      link.href = `/info/${id}`;
      document.body.append(link);
      link.click();
      link.remove();
      return performance.timeOrigin;
    }, next);
    await expect(page).toHaveURL(`/info/${next}`);
    expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
    await expect(links).toBeHidden();

    const retry = page.getByRole('button', { name: 'Retry' });
    await expect(retry).toBeVisible();
    const listed = page.waitForResponse(
      (reply) => new URL(reply.url()).pathname === '/api/shares',
    );
    await retry.click();
    const { searchParams } = new URL((await listed).url());
    expect(searchParams.get('shareableId')).toBe(next);
    expect(searchParams.get('shareableType')).toBe('image');
    expect(searchParams.get('limit')).toBe('100');
    await expect(links).toBeVisible();
    await expect(retry).toBeHidden();
  });

  test('toggles visibility from private to public', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });

    await imageInfoPage.goto(imageId);

    const button = imageInfoPage.visibilityButton;
    await expect(button).toBeVisible();
    await expect(button).toHaveAttribute('aria-label', 'Make public');
    await expect(button).toHaveAttribute('aria-pressed', 'false');

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );

    await imageInfoPage.toggleVisibility(imageId);

    const response = await patchResponse;
    expect(response.ok()).toBe(true);

    await expect(button).toHaveAttribute('aria-label', 'Make private');
    await expect(button).toHaveAttribute('aria-pressed', 'true');

    await page.reload();

    await expect(button).toHaveAttribute('aria-pressed', 'true');
  });

  test('saves a description and persists it across reload', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    const description = `Info description ${Date.now()}`;

    await imageInfoPage.goto(imageId);

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );

    await imageInfoPage.saveDescription(description);
    expect((await patchResponse).ok()).toBe(true);

    await page.reload();

    await expect(page.getByText(description)).toBeVisible();
    await expect(imageInfoPage.visibilityButton).toHaveAttribute(
      'aria-pressed',
      'true',
    );
  });

  test('rejects an over-long description with a toast', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });

    await imageInfoPage.goto(imageId);

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );

    await imageInfoPage.saveDescription('d'.repeat(256));
    expect((await patchResponse).ok()).toBe(false);

    await expect(imageInfoPage.toastMessages()).toHaveText([
      'This value is too long. It should have 255 characters or less.',
    ]);

    await page.reload();

    await expect(imageInfoPage.descriptionEditTrigger).toBeVisible();
  });

  test('adds the image to a collection', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const collectionName = `Info Collection ${Date.now()}`;
    await api.content.createCollection({ name: collectionName });
    const imageId = await api.content.uploadImage({ isPublic: false });

    await imageInfoPage.goto(imageId);

    const addResponse = page.waitForResponse(
      (response) =>
        response.url().includes('/api/collection/') &&
        response.url().includes(`/items/${imageId}`) &&
        response.request().method() === 'POST',
    );

    await imageInfoPage.addToCollection(collectionName);
    await addResponse;

    const collectionList = page
      .locator('a')
      .filter({ hasText: collectionName });
    await expect(collectionList.first()).toBeVisible();
  });

  test('deletes the image and redirects away from the info page', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });

    await imageInfoPage.goto(imageId);
    await expect(page).toHaveURL(new RegExp(`/info/${imageId}`));

    await imageInfoPage.deleteImage();

    await expect(page).not.toHaveURL(/\/info\//);
    await expect(page).toHaveURL(/\/history/);
  });
});

test.describe('Image info page license', { tag: '@serial' }, () => {
  test('saves a license alone and keeps the description and visibility', async ({
    api,
    page,
    imageInfoPage,
    settingsApi,
  }) => {
    await settingsApi.set('image', { enableLicensing: true });

    const imageId = await api.content.uploadImage({ isPublic: true });
    const description = `Licensed description ${Date.now()}`;
    await api.content.updateImage(imageId, { description });

    await imageInfoPage.goto(imageId);
    await expect(imageInfoPage.licenseTrigger).toBeVisible();

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/image/${imageId}`) &&
        response.request().method() === 'PATCH',
    );

    await imageInfoPage.selectLicense('CC BY-SA');
    const response = await patchResponse;
    expect(response.ok()).toBe(true);

    await page.reload();

    await expect(imageInfoPage.licenseTrigger).toHaveText('CC BY-SA');
    await expect(page.getByText(description)).toBeVisible();
    await expect(imageInfoPage.visibilityButton).toHaveAttribute(
      'aria-pressed',
      'true',
    );
  });
});
