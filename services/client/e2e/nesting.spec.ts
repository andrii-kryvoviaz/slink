import { expect, test } from './fixtures/auth.fixture';
import { content, nested } from './helpers/nesting';
import { live } from './helpers/ssr';
import { CommentSection } from './pages/CommentSection';
import { ImageSettingsPage } from './pages/ImageSettingsPage';

test('no button sits inside another button or a link', async ({
  api,
  explorePage,
  historyPage,
  page,
}) => {
  const imageId = await api.content.uploadImage({ isPublic: true });
  const comment = `Nesting ${Date.now()}`;
  await api.content.createComment(imageId, comment);

  await test.step('history', async () => {
    await historyPage.useGridView();
    await historyPage.goto();
    await live(page);
    await expect(historyPage.cardFor(imageId)).toBeVisible();
    await expect(nested(content(page))).toHaveCount(0);
  });

  await test.step('explore with the comments open', async () => {
    await page.goto(`/explore?post=${imageId}`);
    await live(page);
    const comments = new CommentSection(page, imageId);
    await comments.waitForLoaded();
    await expect(comments.row(comment)).toBeVisible();

    await expect(
      comments.root.getByRole('button', { name: /^(Newest|Oldest) first$/ }),
    ).toBeVisible();
    await expect(
      comments.row(comment).getByRole('button', { name: 'Reply', exact: true }),
    ).toBeVisible();
    await expect(
      comments.root.getByRole('link', { name: 'Open in new tab', exact: true }),
    ).toHaveCount(1);
    await expect(nested(explorePage.viewer)).toHaveCount(0);
    await expect(nested(content(page))).toHaveCount(0);
  });

  await test.step('image settings', async () => {
    const settings = new ImageSettingsPage(page);
    await settings.goto();
    await expect(nested(content(page))).toHaveCount(0);
  });
});
