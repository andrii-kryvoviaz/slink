import { expect, test } from '../fixtures/auth.fixture';

const SHARE_LINK_PATTERN = /\/i\/[^/?#]+/;

test.use({
  permissions: ['clipboard-read', 'clipboard-write'],
});

test.describe('Image share link copy', () => {
  test('owner copies the share link, which stays copied until the 1500ms reset', async ({
    api,
    page,
    mediaInfoPage,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });

    await mediaInfoPage.gotoWithPausedClock(async () => {
      await mediaInfoPage.goto(imageId);
      await expect(mediaInfoPage.shareLinkInput).toHaveValue(
        SHARE_LINK_PATTERN,
      );
      await mediaInfoPage.copyShareLinkButton.click();
      await expect(mediaInfoPage.copiedShareLinkButton).toBeVisible();
      await expect(mediaInfoPage.copyShareLinkButton).toBeEnabled();
      await page.evaluate(() => navigator.clipboard.writeText(''));
    });

    await mediaInfoPage.copyShareLinkButton.click();
    await expect(mediaInfoPage.copiedShareLinkButton).toBeDisabled();

    expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(
      await mediaInfoPage.shareLinkInput.inputValue(),
    );

    await page.clock.runFor(1499);
    await expect(mediaInfoPage.copiedShareLinkButton).toBeDisabled();

    await page.clock.runFor(1);
    await expect(mediaInfoPage.copyShareLinkButton).toBeEnabled();
  });

  test('owner sees an error toast and no copied state when the clipboard write fails', async ({
    api,
    page,
    mediaInfoPage,
  }) => {
    await page.addInitScript(() => {
      Clipboard.prototype.writeText = () =>
        Promise.reject(new Error('Clipboard write denied'));
    });

    const imageId = await api.content.uploadImage({ isPublic: false });

    await mediaInfoPage.goto(imageId);
    await expect(mediaInfoPage.shareLinkInput).toHaveValue(SHARE_LINK_PATTERN);

    await mediaInfoPage.copyShareLinkButton.click();

    await expect(await mediaInfoPage.waitForToast()).toContainText(
      'Something went wrong',
    );
    await expect(mediaInfoPage.copiedShareLinkButton).toHaveCount(0);
    await expect(mediaInfoPage.copyShareLinkButton).toBeEnabled();
  });
});
