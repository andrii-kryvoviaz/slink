import { expect, test } from '../fixtures/auth.fixture';
import { unique } from '../helpers/accounts';
import { provisionUser } from '../helpers/provisioning';

const ADMIN_ROUTES = [
  '/admin/dashboard',
  '/admin/user',
  '/admin/settings/customization',
  '/admin/settings/image',
  '/admin/settings/security',
  '/admin/settings/sso',
  '/admin/settings/storage',
];

test.describe('Admin route guard', () => {
  test(
    'redirects an anonymous visitor from every admin route to login',
    { tag: '@anonymous' },
    async ({ request }) => {
      for (const route of ADMIN_ROUTES) {
        const response = await request.get(route, { maxRedirects: 0 });

        expect(response.status(), route).toBe(302);
        expect(response.headers()['location'], route).toMatch(
          /^\/profile\/login/,
        );
      }
    },
  );

  test('keeps a non-admin user out of every admin route', async ({
    signIn,
  }) => {
    const account = unique('guard');
    await provisionUser(account);
    const { request } = await signIn(account);

    for (const route of ADMIN_ROUTES) {
      const response = await request.get(route);

      expect(response.status(), route).toBe(404);
    }
  });
});
