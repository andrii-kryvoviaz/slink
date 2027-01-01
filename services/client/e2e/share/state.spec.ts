import { expect, test } from '@e2e/fixtures/auth.fixture';
import type { Gate } from '@e2e/helpers/gate';

const timing = { expires: 3 * 60 * 60 * 1000 } as const;

for (const attribute of ['expiration', 'password'] as const) {
  for (const outcome of ['failed', 'delayed'] as const) {
    test(`removing ${attribute} after a ${outcome} publication clears its previously saved value on retry`, async ({
      hold,
      api,
      page,
      mediaInfoPage,
    }) => {
      const image = await api.content.uploadImage({ isPublic: false });
      await mediaInfoPage.goto(image);
      await expect(page.locator('html')).toHaveAttribute('data-ready', '');
      await expect(mediaInfoPage.copyShareLinkButton).toBeEnabled();
      if (attribute === 'expiration') {
        await page
          .getByRole('button', { name: 'Expiration', exact: true })
          .click();
        await page.getByRole('button', { name: '7 days', exact: true }).click();
      } else {
        await page
          .getByRole('button', { name: 'Password', exact: true })
          .click();
        await page
          .getByPlaceholder('Enter a password')
          .fill('Partially saved password');
        await page.getByRole('button', { name: 'Set', exact: true }).click();
      }
      const endpoint = /\/api\/share\/[^/]+\/publish$/;
      const attempted = page.waitForResponse(endpoint);
      let publication: Gate | undefined;
      if (outcome === 'failed') {
        await page.route(
          endpoint,
          (route) =>
            route.fulfill({
              status: 503,
              json: { message: 'Publication could not finish.' },
            }),
          { times: 1 },
        );
        await mediaInfoPage.copyShareLinkButton.click();
        expect((await attempted).status()).toBe(503);
      } else {
        publication = await hold(endpoint, 'PUT', { fetched: true });
        await mediaInfoPage.copyShareLinkButton.click();
        await publication.started;
      }
      const partial = await api.shares.createMediaShare(image);
      if (attribute === 'expiration') expect(partial.expiresAt).not.toBeNull();
      else expect(partial.requiresPassword).toBe(true);
      await page
        .getByRole('button', { name: `Remove ${attribute}`, exact: true })
        .click();
      publication?.release();
      await attempted;
      await expect(mediaInfoPage.copyShareLinkButton).toBeEnabled();
      const published = page.waitForResponse(
        (response) =>
          new URL(response.url()).pathname ===
            `/api/share/${partial.shareId}/publish` &&
          response.request().method() === 'PUT' &&
          response.ok(),
      );
      await mediaInfoPage.copyShareLinkButton.click();
      await published;
      await expect(mediaInfoPage.copiedShareLinkButton).toBeVisible();
      const removed = await api.shares.createMediaShare(image);
      expect(removed.shareId).toBe(partial.shareId);
      if (attribute === 'expiration') expect(removed.expiresAt).toBeNull();
      else expect(removed.requiresPassword).toBe(false);
    });
  }
}

test.use({ permissions: ['clipboard-read', 'clipboard-write'] });

test('copying an existing protected share without edits preserves its password and expiration', async ({
  api,
  page,
  mediaInfoPage,
}) => {
  const image = await api.content.uploadImage({ isPublic: false });
  const share = await api.shares.publishMediaShare(image);
  await api.shares.setSharePassword(
    share.shareId,
    'Existing protection password',
  );
  const expires = new Date(
    (await api.serverTime()) + timing.expires,
  ).toISOString();
  await api.shares.setShareExpiration(share.shareId, expires);
  const protectedShare = await api.shares.createMediaShare(image);
  await mediaInfoPage.goto(image);
  await expect(page.locator('html')).toHaveAttribute('data-ready', '');
  await expect(mediaInfoPage.copyShareLinkButton).toBeEnabled();
  await mediaInfoPage.copyShareLinkButton.click();
  await expect(mediaInfoPage.copiedShareLinkButton).toBeVisible();
  const copied = await api.shares.createMediaShare(image);
  expect(copied.shareId).toBe(share.shareId);
  expect(copied.requiresPassword).toBe(true);
  expect(copied.expiresAt).toEqual(protectedShare.expiresAt);
});

for (const attribute of ['expiration', 'password'] as const) {
  test(`a published share can retry a failed ${attribute} change from the same controls`, async ({
    api,
    page,
    sharesPage,
  }) => {
    const image = await api.content.uploadImage({ isPublic: false });
    const share = await api.shares.publishMediaShare(image);
    if (attribute === 'password') {
      await api.shares.setSharePassword(
        share.shareId,
        'Existing share password',
      );
    }
    await sharesPage.goto();
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    const row = sharesPage.rowForMedia(image);
    const options = sharesPage.actionsPopover;
    await sharesPage.actionsTriggerFor(row).click();
    const password = attribute === 'password';
    await options
      .getByRole('button', {
        name: password ? /^Password Protected/ : /^Expiration Not set/,
      })
      .click();
    const apply = options.getByRole('button', {
      name: password ? 'Remove' : '7 days',
      exact: true,
    });

    const endpoint = `**/api/share/${share.shareId}/${attribute}`;
    await page.route(
      endpoint,
      (route) =>
        route.fulfill({
          status: 503,
          json: { message: 'Temporary share failure' },
        }),
      { times: 1 },
    );
    const failed = page.waitForResponse(endpoint);
    await apply.click();
    expect((await failed).status()).toBe(503);
    const unchanged = await api.shares.createMediaShare(image);
    if (password) {
      expect(unchanged.requiresPassword).toBe(true);
    } else {
      expect(unchanged.expiresAt).toBeNull();
    }
    await expect(apply).toBeEnabled();

    if (!password) {
      await options
        .getByRole('button', { name: 'Back to options', exact: true })
        .click();
      const expiration = options.getByRole('button', {
        name: 'Expiration Not set',
        exact: true,
      });
      await expect(expiration).toBeVisible();
      await expiration.click();
    }

    const retry = page.waitForResponse(endpoint);
    await apply.click();
    expect((await retry).ok()).toBe(true);
    await expect(apply).toBeHidden();
    const saved = await api.shares.createMediaShare(image);
    if (password) {
      expect(saved.requiresPassword).toBe(false);
    } else {
      expect(saved.expiresAt).not.toBeNull();
    }
  });
}

test('a rejected expiration removal keeps the persisted expiration in its table row', async ({
  api,
  page,
  sharesPage,
}) => {
  const image = await api.content.uploadImage({ isPublic: false });
  const share = await api.shares.publishMediaShare(image);
  await api.shares.setShareExpiration(
    share.shareId,
    new Date((await api.serverTime()) + timing.expires).toISOString(),
  );
  await sharesPage.goto();
  await expect(page.locator('html')).toHaveAttribute('data-ready', '');
  const row = sharesPage.rowForMedia(image);
  const expires = await sharesPage.expiresCell(row);
  const label = await expires.innerText();
  await page.route(`**/api/share/${share.shareId}/expiration`, (route) =>
    route.fulfill({
      status: 503,
      json: { message: 'Expiration could not be saved.' },
    }),
  );
  await sharesPage.actionsTriggerFor(row).click();
  await sharesPage.actionsPopover
    .getByRole('button', { name: /^Expiration Expires / })
    .click();
  const failed = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname ===
        `/api/share/${share.shareId}/expiration` && response.status() === 503,
  );
  await sharesPage.actionsPopover
    .getByRole('button', { name: 'Remove', exact: true })
    .click();
  await failed;
  expect((await api.shares.createMediaShare(image)).expiresAt).not.toBeNull();
  await expect(expires).toHaveText(label);
});

test('removing a published expiration updates its table row without refreshing', async ({
  api,
  page,
  sharesPage,
}) => {
  const image = await api.content.uploadImage({ isPublic: false });
  const share = await api.shares.publishMediaShare(image);
  await api.shares.setShareExpiration(
    share.shareId,
    new Date((await api.serverTime()) + timing.expires).toISOString(),
  );
  await sharesPage.goto();
  await expect(page.locator('html')).toHaveAttribute('data-ready', '');
  const row = sharesPage.rowForMedia(image);
  const expires = await sharesPage.expiresCell(row);
  await expect(expires).not.toHaveText('—');
  const header = await page.locator('header').first().elementHandle();
  await sharesPage.actionsTriggerFor(row).click();
  await sharesPage.actionsPopover
    .getByRole('button', { name: /^Expiration Expires / })
    .click();
  const saved = page.waitForResponse(
    (response) =>
      new URL(response.url()).pathname ===
        `/api/share/${share.shareId}/expiration` &&
      response.request().method() === 'PUT' &&
      response.ok(),
  );
  await sharesPage.actionsPopover
    .getByRole('button', { name: 'Remove', exact: true })
    .click();
  await saved;
  expect((await api.shares.createMediaShare(image)).expiresAt).toBeNull();
  await expect(expires).toHaveText('—');
  expect(await header!.evaluate((element) => element.isConnected)).toBe(true);
});

for (const attribute of ['expiration', 'password'] as const) {
  test(`copying an image share persists explicit ${attribute} removal after its first publication`, async ({
    api,
    page,
    mediaInfoPage,
  }) => {
    const image = await api.content.uploadImage({ isPublic: false });
    await mediaInfoPage.goto(image);
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    await expect(mediaInfoPage.copyShareLinkButton).toBeEnabled();
    if (attribute === 'expiration') {
      await page
        .getByRole('button', { name: 'Expiration', exact: true })
        .click();
      await page.getByRole('button', { name: '7 days', exact: true }).click();
    } else {
      await page.getByRole('button', { name: 'Password', exact: true }).click();
      await page
        .getByPlaceholder('Enter a password')
        .fill('Explicit removal password');
      await page.getByRole('button', { name: 'Set', exact: true }).click();
    }
    await mediaInfoPage.copyShareLinkButton.click();
    await expect(mediaInfoPage.copiedShareLinkButton).toBeVisible();
    const published = await api.shares.createMediaShare(image);
    if (attribute === 'expiration') expect(published.expiresAt).not.toBeNull();
    else expect(published.requiresPassword).toBe(true);

    await page
      .getByRole('button', { name: `Remove ${attribute}`, exact: true })
      .click();
    await expect(mediaInfoPage.copyShareLinkButton).toBeEnabled();
    const saved = page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname ===
          `/api/share/${published.shareId}/publish` &&
        response.request().method() === 'PUT' &&
        response.ok(),
    );
    await mediaInfoPage.copyShareLinkButton.click();
    await saved;
    await expect(mediaInfoPage.copiedShareLinkButton).toBeVisible();
    const removed = await api.shares.createMediaShare(image);
    expect(removed.shareId).toBe(published.shareId);
    if (attribute === 'expiration') expect(removed.expiresAt).toBeNull();
    else expect(removed.requiresPassword).toBe(false);
  });
}

for (const attribute of ['expiration', 'password'] as const) {
  test(`a ${attribute} save that finishes after its panel was reopened keeps the new panel open`, async ({
    hold,
    api,
    page,
    sharesPage,
  }) => {
    const image = await api.content.uploadImage({ isPublic: false });
    const share = await api.shares.publishMediaShare(image);
    await sharesPage.goto();
    await expect(page.locator('html')).toHaveAttribute('data-ready', '');
    const row = sharesPage.rowForMedia(image);
    const options = sharesPage.actionsPopover;
    const password = attribute === 'password';
    const entry = options.getByRole('button', {
      name: password ? /^Password / : /^Expiration /,
    });
    const remove = options.getByRole('button', { name: 'Remove', exact: true });

    const save = await hold(
      `**/api/share/${share.shareId}/${attribute}`,
      'PUT',
      { fetched: true },
    );

    await sharesPage.actionsTriggerFor(row).click();
    await entry.click();
    if (password) {
      await options
        .getByPlaceholder('Enter a password')
        .fill('Reopened panel password');
      await options.getByRole('button', { name: 'Set', exact: true }).click();
    } else {
      await options
        .getByRole('button', { name: '7 days', exact: true })
        .click();
    }
    await save.started;

    await page.keyboard.press('Escape');
    await expect(options).toHaveCount(0);
    await sharesPage.actionsTriggerFor(row).click();
    await entry.click();
    await expect(remove).toBeHidden();

    const saved = page.waitForResponse(
      (response) =>
        new URL(response.url()).pathname ===
          `/api/share/${share.shareId}/${attribute}` && response.ok(),
    );
    save.release();
    await saved;

    await expect(remove).toBeVisible();
    await expect(
      options.getByRole('button', { name: 'Back to options', exact: true }),
    ).toBeVisible();
    if (password) {
      await expect(options.getByPlaceholder('Replace password')).toBeVisible();
    } else {
      await expect(options.getByText('Link expires')).toBeVisible();
    }
    const persisted = await api.shares.createMediaShare(image);
    if (password) expect(persisted.requiresPassword).toBe(true);
    else expect(persisted.expiresAt).not.toBeNull();
  });
}

test('the expiration status tooltip is translated while a change is saving', async ({
  hold,
  api,
  page,
  sharesPage,
  localeHelper,
}) => {
  const image = await api.content.uploadImage({ isPublic: false });
  const share = await api.shares.publishMediaShare(image);
  await localeHelper.set('de');
  await sharesPage.goto();
  await expect(page.locator('html')).toHaveAttribute('data-ready', '');
  const row = sharesPage.rowForMedia(image);
  await row
    .getByRole('button', { name: 'Veröffentlichungsaktionen' })
    .first()
    .click();
  await sharesPage.actionsPopover
    .getByRole('button', { name: /^Ablauf/ })
    .click();
  await hold(`**/api/share/${share.shareId}/expiration`, 'PUT');
  try {
    await sharesPage.actionsPopover
      .getByRole('button', { name: /^7 Tage/ })
      .click();
    await expect(
      sharesPage.actionsPopover.getByTitle('Ablauf wird gespeichert'),
    ).toBeVisible();
  } finally {
    await localeHelper.reset();
  }
});
