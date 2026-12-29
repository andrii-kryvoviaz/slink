import { expect, test } from '@e2e/fixtures/auth.fixture';
import { changes, items } from '@e2e/helpers/explore';
import { live } from '@e2e/helpers/ssr';
import type { Page } from '@playwright/test';

async function refresh(page: Page) {
  await page.route(
    `**${items}`,
    async (route) => {
      const response = await route.fetch();
      await route.fulfill({
        response,
        headers: { ...response.headers(), 'x-auth-refreshed': 'true' },
      });
    },
    { times: 1 },
  );
}

test.describe('Image info page actions', () => {
  test('copy retries the current format after cancelled loads and a failed replacement', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    await page
      .context()
      .grantPermissions(['clipboard-read', 'clipboard-write']);
    await page.bringToFront();
    const imageId = await api.content.uploadImage({ isPublic: false });
    const created = new Map<string, string>();
    const first = Promise.withResolvers<void>();
    const second = Promise.withResolvers<void>();
    const release = Promise.withResolvers<void>();
    const publications: string[] = [];
    let jpgs = 0;
    page.on('request', (request) => {
      const { pathname } = new URL(request.url());
      if (
        pathname.startsWith('/api/share/') &&
        pathname.endsWith('/publish') &&
        request.method() === 'PUT'
      ) {
        publications.push(pathname);
      }
    });
    await page.route(`**/api/media/${imageId}/shares*`, async (route) => {
      if (route.request().method() !== 'POST') return route.fallback();
      const format =
        new URL(route.request().url()).searchParams.get('format') ?? 'original';
      if (format === 'jpg' && ++jpgs === 2) {
        await route.fulfill({
          status: 503,
          json: { message: 'Temporary share failure' },
        });
        return;
      }
      const response = await route.fetch();
      const payload: { shareId?: unknown; data?: { shareId?: unknown } } =
        await response.json();
      const id = payload.shareId ?? payload.data?.shareId;
      if (typeof id !== 'string') throw new Error('Expected a share ID');
      created.set(id, format);
      if (format === 'jpg' && jpgs === 1) {
        first.resolve();
        await release.promise;
      } else if (format === 'webp') {
        second.resolve();
        await release.promise;
      }
      await route.fulfill({ response });
    });

    const initial = page.waitForResponse(
      (response) =>
        response.request().method() === 'POST' &&
        new URL(response.url()).pathname === `/api/media/${imageId}/shares` &&
        response.ok(),
    );
    await imageInfoPage.goto(imageId);
    await (await initial).finished();
    await expect(imageInfoPage.copyShareLinkButton).toBeEnabled();
    const formats = page.getByLabel('Image format selection');
    try {
      await formats.getByText('JPG', { exact: true }).click();
      await first.promise;
      await formats.getByText('WebP', { exact: true }).click();
      await second.promise;
      const failed = page.waitForResponse(
        (response) =>
          response.request().method() === 'POST' &&
          new URL(response.url()).pathname === `/api/media/${imageId}/shares` &&
          response.status() === 503,
      );
      await formats.getByText('JPG', { exact: true }).click();
      await failed;
      release.resolve();
      await expect(imageInfoPage.copyShareLinkButton).toBeEnabled();
      await imageInfoPage.copyShareLinkButton.click();
      await expect
        .poll(() => jpgs, {
          message:
            'Copy must retry the current JPG composition after its failed load',
        })
        .toBe(3);
      await expect.poll(() => publications.length).toBe(1);
      const id = publications[0].split('/')[3];
      expect(created.get(id)).toBe('jpg');
      await expect(imageInfoPage.copiedShareLinkButton).toBeVisible();
      const expected = await imageInfoPage.shareLinkInput.inputValue();
      await expect
        .poll(() => page.evaluate(() => navigator.clipboard.readText()))
        .toBe(expected);
    } finally {
      release.resolve();
    }
  });

  test('a visibility write reconciles the same feed after its table action is destroyed', async ({
    hold,
    api,
    page,
    historyPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    await historyPage.useTableView();
    await historyPage.goto();
    const row = historyPage.tableRowFor(imageId);
    await expect(row).toBeVisible();
    const update = await hold(`**${items}`, 'DELETE');

    await row.hover();
    await row
      .getByRole('button', { name: 'Image actions', exact: true })
      .click();
    await page
      .getByRole('menuitem', { name: 'Make private', exact: true })
      .click();
    await update.started;
    await historyPage.switchViewMode('Grid');
    const card = historyPage.cardFor(imageId);
    await expect(card).toBeVisible();
    const completed = page.waitForResponse((response) =>
      changes(response.request(), 'DELETE'),
    );
    update.release();
    expect((await completed).ok()).toBe(true);
    await expect
      .poll(() => api.content.getImageVisibility(imageId))
      .toBe(false);
    await card.getByRole('status').hover();
    await expect(
      page.getByText('This image is private', { exact: true }),
    ).toBeVisible();
  });

  test('shows only the current image bookmarkers after same-document navigation', async ({
    hold,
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
    const listing = await hold(
      (url) => url.pathname === `/api/media/${next}/bookmarkers`,
      'GET',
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
    await expect(page.getByText(name, { exact: true })).toBeHidden();
    await expect(old).toBeHidden();
    listing.release();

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

    let refused = false;
    await page.route(
      (url) => url.pathname === `/api/media/${next}/shares`,
      (route) => {
        if (route.request().method() !== 'GET' || refused)
          return route.fallback();
        refused = true;
        return route.fulfill({ status: 503, json: {} });
      },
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
      (reply) =>
        reply.request().method() === 'GET' &&
        new URL(reply.url()).pathname.endsWith('/shares'),
    );
    await retry.click();
    const { pathname, searchParams } = new URL((await listed).url());
    expect(pathname).toBe(`/api/media/${next}/shares`);
    expect(searchParams.get('limit')).toBe('100');
    await expect(links).toBeVisible();
    await expect(retry).toBeHidden();
  });

  test('makes an image private that was made private elsewhere', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    await imageInfoPage.goto(imageId);
    const button = imageInfoPage.visibilityButton;
    await expect(button).toHaveAttribute('aria-label', 'Make private');
    await api.content.setMediaVisibility([imageId], false);

    await imageInfoPage.toggleVisibility(imageId);

    await expect(button).toHaveAttribute('aria-label', 'Make public');
    await expect(button).toHaveAttribute('aria-pressed', 'false');
    await expect(page.getByText(/^Failed to update visibility/)).toHaveCount(0);
    expect(await api.content.getImageVisibility(imageId)).toBe(false);
  });

  test('keeps the visibility of an image that was deleted elsewhere', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: true });
    await imageInfoPage.goto(imageId);
    const button = imageInfoPage.visibilityButton;
    await expect(button).toHaveAttribute('aria-label', 'Make private');
    await live(page, button);
    await api.content.deleteImage(imageId);

    await button.click();

    await expect(
      page.getByText('Failed to update visibility. Please try again later.', {
        exact: true,
      }),
    ).toBeVisible();
    await expect(button).toHaveAttribute('aria-label', 'Make private');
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

    const published = page.waitForResponse((response) =>
      changes(response.request(), 'POST'),
    );

    await imageInfoPage.toggleVisibility(imageId);

    const response = await published;
    expect(response.ok()).toBe(true);

    await expect(button).toHaveAttribute('aria-label', 'Make private');
    await expect(button).toHaveAttribute('aria-pressed', 'true');

    await page.reload();

    await expect(button).toHaveAttribute('aria-pressed', 'true');
  });

  test('refreshes fresh server fields without remounting the same image', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage();
    await api.content.updateImage(imageId, {
      description: 'Original info description',
    });
    await imageInfoPage.goto(imageId);
    await expect(
      page.getByText('Original info description', { exact: true }),
    ).toBeVisible();
    await api.content.updateImage(imageId, {
      description: 'Fresh info description',
    });
    await refresh(page);
    await imageInfoPage.toggleVisibility(imageId);
    await expect(
      page.getByText('Fresh info description', { exact: true }),
    ).toBeVisible();
    await expect(
      page.getByText('Original info description', { exact: true }),
    ).toBeHidden();
  });

  for (const kind of ['tags', 'collections'] as const) {
    test(`direct info ${kind} picker preserves preassigned siblings`, async ({
      api,
      page,
      imageInfoPage,
    }) => {
      const image = await api.content.uploadImage();
      const prefix = `Members ${kind} ${Date.now()}`;
      const names = {
        tag: `${prefix} existing tag`,
        extra: `${prefix} new tag`,
        collection: `${prefix} existing collection`,
        added: `${prefix} new collection`,
      };
      const tag = await api.content.createTag(names.tag);
      const extra = await api.content.createTag(names.extra);
      const collection = await api.content.createCollection({
        name: names.collection,
      });
      const added = await api.content.createCollection({ name: names.added });
      await api.content.tagImage(image, tag);
      await api.content.addImageToCollection(collection, image);

      await imageInfoPage.goto(image);
      await expect(imageInfoPage.tagLink(names.tag)).toBeVisible();
      await expect(imageInfoPage.collectionLink(collection)).toBeVisible();
      const origin = await page.evaluate(() => performance.timeOrigin);
      const path =
        kind === 'tags'
          ? `/api/media/${image}/tags/${extra}`
          : `/api/feeds/${added}/items`;
      const choose = async (method: 'POST' | 'DELETE') => {
        const response = page.waitForResponse(
          (response) =>
            new URL(response.url()).pathname === path &&
            response.request().method() === method,
        );
        if (kind === 'tags') {
          await imageInfoPage.searchTags(names.extra);
          await imageInfoPage.tagPickerItem(names.extra).click();
        } else {
          await imageInfoPage.searchCollections(names.added);
          await imageInfoPage.collectionPickerItem(names.added).click();
        }
        expect((await response).ok()).toBe(true);
        await page.keyboard.press('Escape');
        if (kind === 'tags') {
          await expect(imageInfoPage.tagPicker).toHaveCount(0);
        } else {
          await expect(imageInfoPage.collectionPicker).toHaveCount(0);
        }
      };

      await choose('POST');
      await expect(imageInfoPage.tagLink(names.tag)).toBeVisible();
      await expect(imageInfoPage.collectionLink(collection)).toBeVisible();
      if (kind === 'tags')
        await expect(imageInfoPage.tagLink(names.extra)).toBeVisible();
      else await expect(imageInfoPage.collectionLink(added)).toBeVisible();

      await choose('DELETE');
      await expect(imageInfoPage.tagLink(names.tag)).toBeVisible();
      await expect(imageInfoPage.collectionLink(collection)).toBeVisible();
      if (kind === 'tags')
        await expect(imageInfoPage.tagLink(names.extra)).toHaveCount(0);
      else await expect(imageInfoPage.collectionLink(added)).toHaveCount(0);
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
    });
  }

  test('picker membership after external untag matches the refetched image', async ({
    api,
    page,
    imageInfoPage,
  }) => {
    const imageId = await api.content.uploadImage();
    const name = `Refresh tag ${Date.now()}`;
    const tagId = await api.content.createTag(name);
    await imageInfoPage.goto(imageId);
    await imageInfoPage.searchTags(name);
    await imageInfoPage.tagPickerItem(name).click();
    await expect
      .poll(() => api.content.getImageTagIds(imageId))
      .toContain(tagId);
    await page.keyboard.press('Escape');
    await expect(imageInfoPage.tagLink(name)).toBeVisible();

    await api.content.untagImage(imageId, tagId);
    await refresh(page);
    await imageInfoPage.toggleVisibility(imageId);

    await expect(imageInfoPage.tagLink(name)).toHaveCount(0);
    await expect
      .poll(() => api.content.getImageTagIds(imageId))
      .not.toContain(tagId);
    await imageInfoPage.searchTags(name);
    await expect(imageInfoPage.tagPickerItem(name)).toHaveAttribute(
      'aria-pressed',
      'false',
    );
  });

  for (const setting of ['visibility', 'license']) {
    test(
      `owner image errors after navigation stay off the next page (${setting})`,
      {
        tag: setting === 'license' ? '@serial' : [],
      },
      async ({ hold, api, page, imageInfoPage, settingsApi }) => {
        if (setting === 'license')
          await settingsApi.set('media', { enableLicensing: true });
        const imageId = await api.content.uploadImage({
          isPublic: setting === 'license',
        });
        await imageInfoPage.goto(imageId);
        const origin = await page.evaluate(() => performance.timeOrigin);
        const [method, path] =
          setting === 'visibility'
            ? ['POST', items]
            : ['PATCH', `/api/media/${imageId}`];
        const update = await hold(`**${path}`, method, { every: true });
        if (setting === 'visibility') {
          await expect(async () => {
            const request = page.waitForRequest(
              (request) =>
                request.method() === method &&
                new URL(request.url()).pathname === path,
              { timeout: 1000 },
            );
            await imageInfoPage.visibilityButton.click();
            await request;
          }).toPass({ timeout: 15000 });
        } else {
          await imageInfoPage.selectLicense('CC BY-SA');
        }
        await update.started;
        await page.getByRole('link', { name: 'History', exact: true }).click();
        await expect(page).toHaveURL(/\/history$/);
        expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);

        const failed = page.waitForResponse(
          (response) =>
            new URL(response.url()).pathname === path &&
            response.status() === 503,
        );
        update.release((route) =>
          route.fulfill({
            status: 503,
            json: { message: 'Temporary image update failure' },
          }),
        );
        await (await failed).finished();
        await page.evaluate(
          () =>
            new Promise<void>((done) =>
              requestAnimationFrame(() => requestAnimationFrame(() => done())),
            ),
        );
        expect(await page.locator('[data-sonner-toast]').count()).toBe(0);
      },
    );
  }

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
        response.url().includes(`/api/media/${imageId}`) &&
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
        response.url().includes(`/api/media/${imageId}`) &&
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
        /\/api\/feeds\/[^/]+\/items$/.test(response.url()) &&
        response.request().method() === 'POST',
    );

    await imageInfoPage.addToCollection(collectionName);
    expect((await addResponse).request().postDataJSON()).toEqual({
      resourceIds: [imageId],
    });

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
    await settingsApi.set('media', { enableLicensing: true });

    const imageId = await api.content.uploadImage({ isPublic: true });
    const description = `Licensed description ${Date.now()}`;
    await api.content.updateImage(imageId, { description });

    await imageInfoPage.goto(imageId);
    await expect(imageInfoPage.licenseTrigger).toBeVisible();

    const patchResponse = page.waitForResponse(
      (response) =>
        response.url().includes(`/api/media/${imageId}`) &&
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

  test('a pending description save leaves visibility, delete and license idle', async ({
    hold,
    api,
    page,
    imageInfoPage,
    settingsApi,
  }) => {
    await settingsApi.set('media', { enableLicensing: true });

    const imageId = await api.content.uploadImage({ isPublic: false });
    const description = `Held description ${Date.now()}`;
    const path = `/api/media/${imageId}`;

    await imageInfoPage.goto(imageId);
    await expect(imageInfoPage.licenseTrigger).toBeVisible();

    const update = await hold(`**${path}`, 'PATCH');

    const saved = page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname === path &&
        response.request().method() === 'PATCH',
    );
    await imageInfoPage.saveDescription(description);
    await update.started;

    await expect(imageInfoPage.visibilityButton).toBeEnabled();
    await expect(imageInfoPage.deleteTrigger).toBeEnabled();
    await expect(page.getByText('Saving...')).toBeHidden();

    update.release();
    expect((await saved).ok()).toBe(true);

    await expect(page.getByText(description, { exact: true })).toBeVisible();
    await page.reload();
    await expect(page.getByText(description, { exact: true })).toBeVisible();
  });
});
