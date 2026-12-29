import { expect, test } from '@e2e/fixtures/auth.fixture';

for (const { stored, visible } of [
  { stored: { imageCount: false }, visible: false },
  { stored: { imageCount: false, resourceCount: true }, visible: true },
]) {
  test(
    `the count column is ${visible ? 'shown' : 'hidden'} for the stored columns ${JSON.stringify(stored)}`,
    { tag: '@sc-1226' },
    async ({ api, layoutControls, page }) => {
      const name = `Columns${Date.now()}`;
      await api.content.createTag(name);
      await layoutControls.setSettingCookie(
        'tags',
        JSON.stringify({ viewMode: 'table' }),
      );
      await layoutControls.setSettingCookie(
        'table',
        JSON.stringify({ tags: { columnVisibility: stored } }),
      );

      await page.goto(`/tags?search=${name}`);

      const header = (label: string) =>
        page.getByRole('columnheader', { name: label, exact: true });
      await expect(
        page.getByRole('row').filter({ hasText: name }),
      ).toBeVisible();
      await expect(header('Children')).toBeVisible();
      await expect(header('Images')).toHaveCount(visible ? 1 : 0);
    },
  );
}
