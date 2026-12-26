import { expect, test } from '@e2e/fixtures/auth.fixture';
import { type Account, unique } from '@e2e/helpers/accounts';
import type { ApiClient } from '@e2e/helpers/api';
import { provisionUser } from '@e2e/helpers/provisioning';
import { live } from '@e2e/helpers/ssr';
import type { APIRequestContext } from '@playwright/test';

const password = 'SharePass123!';
const unknown = {
  collection: '/collection/00000000-0000-4000-8000-000000000000',
  code: '/c/zzzzzzzz',
} as const;

async function seed(owner: ApiClient) {
  const name = `Members collection ${Date.now()}`;
  const id = await owner.content.createCollection({ name });
  const image = await owner.content.uploadImage({ isPublic: false });
  await owner.content.addImageToCollection(id, image);
  const share = await owner.shares.publishCollectionShare(id);

  return {
    id,
    name,
    share: share.shareId,
    collection: `/collection/${id}`,
    code: `/c/${owner.shares.getShortCode(share)}`,
  };
}

async function answer(request: APIRequestContext, path: string) {
  const response = await request.get(path, { maxRedirects: 0 });

  return {
    status: response.status(),
    location: response.headers()['location'],
  };
}

test.describe(
  'Collection share that requires sign-in',
  { tag: ['@anonymous', '@serial'] },
  () => {
    let visitor: Account;
    let owner: ApiClient;
    let shared: Awaited<ReturnType<typeof seed>>;

    test.beforeEach(async ({ settingsApi }) => {
      visitor = unique('share-visitor');
      await provisionUser(visitor);
      owner = await provisionUser(unique('share-owner'));
      shared = await seed(owner);
      await settingsApi.set('access', {
        allowUnauthenticatedAccess: true,
        requireAuthForCollectionShares: true,
      });
    });

    for (const link of ['code', 'collection'] as const) {
      test(`the ${link} link opens the collection after signing in`, async ({
        page,
        loginPage,
      }) => {
        await page.goto(shared[link]);
        await expect(page).toHaveURL(/\/profile\/login$/);
        await expect(loginPage.heading).toBeVisible();
        await live(page);

        await loginPage.enter(visitor.username, visitor.password);

        await expect(page).toHaveURL(new RegExp(`${shared.collection}$`));
        await expect(
          page.getByRole('heading', { name: shared.name, exact: true }),
        ).toBeVisible();
      });
    }

    test('answers the same whether or not the collection exists', async ({
      request,
    }) => {
      const locked = await seed(owner);
      await owner.shares.setSharePassword(locked.share, password);
      const login = { status: 302, location: '/profile/login' };

      for (const path of [
        shared.collection,
        shared.code,
        locked.collection,
        locked.code,
        unknown.collection,
        unknown.code,
      ]) {
        expect(await answer(request, path), path).toEqual(login);
      }
    });

    test('a collection published to explore stays open to guests', async ({
      page,
    }) => {
      await owner.content.setMediaVisibility([shared.id], true);

      for (const path of [shared.collection, shared.code]) {
        await page.goto(path);
        await expect(page).toHaveURL(new RegExp(`${shared.collection}$`));
        await expect(
          page.getByRole('heading', { name: shared.name, exact: true }),
        ).toBeVisible();
      }
    });
  },
);
