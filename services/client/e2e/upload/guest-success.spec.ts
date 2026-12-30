import { expect, test } from '../fixtures/auth.fixture';
import { CHUNK_URL } from '../helpers/chunkedUpload';
import { createSsoProvider, deleteSsoProviders } from '../helpers/ssoProviders';
import { createUniqueVideo } from '../helpers/uniqueVideo';
import type { UploadPage } from '../pages/UploadPage';

const PREFIX = 'e2e-guest-success';
const VIDEO = 'sample.webm';

const expectNoGuestOffer = async (uploadPage: UploadPage) => {
  await expect(uploadPage.createAccountLink).toHaveCount(0);
  await expect(uploadPage.guestNoticeHeading).toHaveCount(0);
  await expect(uploadPage.guestNoticeBody).toHaveCount(0);
};

test.describe(
  'Guest upload success screen',
  { tag: ['@serial', '@anonymous', '@sc-1188'] },
  () => {
    test.beforeEach(async ({ api, settingsApi }) => {
      await createSsoProvider(api, PREFIX);
      await settingsApi.set('access', {
        allowGuestUploads: true,
        allowUnauthenticatedAccess: false,
      });
    });

    test.afterEach(({ api }) => deleteSsoProviders(api, PREFIX));

    test('offers Create Account and the notice when a guest can sign up', async ({
      settingsApi,
      uploadPage,
    }) => {
      await settingsApi.set('user', {
        allowRegistration: true,
        localAuthEnabled: true,
      });

      await uploadPage.goto();
      await uploadPage.uploadUniqueImage();
      await uploadPage.waitForSuccess();

      await expect(uploadPage.uploadAnotherButton).toBeVisible();
      await expect(uploadPage.createAccountLink).toHaveAttribute(
        'href',
        '/profile/signup',
      );
      await expect(uploadPage.guestNoticeHeading).toBeVisible();
      await expect(uploadPage.guestNoticeBody).toBeVisible();
      await expect(uploadPage.viewHistoryAction).toHaveCount(0);
    });

    test('does not call an uploaded video an image', async ({
      settingsApi,
      uploadPage,
      page,
    }) => {
      await settingsApi.set('user', {
        allowRegistration: true,
        localAuthEnabled: true,
      });
      const { name, type, buffer } = createUniqueVideo(VIDEO);
      await page.route(CHUNK_URL, (route) =>
        route.fulfill({ status: 201, json: { id: crypto.randomUUID() } }),
      );

      await uploadPage.goto();
      await uploadPage.uploadBuffer({ name, mimeType: type, buffer });
      await uploadPage.waitForSuccess();

      await expect(
        page.getByText('Your file has been successfully uploaded to Slink.'),
      ).toBeVisible();
      await expect(uploadPage.uploadAnotherButton).toBeVisible();
      await expect(uploadPage.guestNoticeBody).toBeVisible();
      await expect(page.locator('main')).not.toContainText(/image/i);
    });

    const signupUnavailable = [
      {
        name: 'local auth off, registration allowed',
        user: { allowRegistration: true, localAuthEnabled: false },
      },
      {
        name: 'local auth off, registration closed',
        user: { allowRegistration: false, localAuthEnabled: false },
      },
      {
        name: 'registration closed, local auth on',
        user: { allowRegistration: false, localAuthEnabled: true },
      },
    ];

    for (const { name, user } of signupUnavailable) {
      test(`leaves only Upload Another File with ${name}`, async ({
        settingsApi,
        uploadPage,
      }) => {
        await settingsApi.set('user', user);

        await uploadPage.goto();
        await uploadPage.uploadUniqueImage();
        await uploadPage.waitForSuccess();

        await expect(uploadPage.uploadAnotherButton).toBeVisible();
        await expect(uploadPage.viewHistoryAction).toHaveCount(0);
        await expectNoGuestOffer(uploadPage);
      });
    }
  },
);
