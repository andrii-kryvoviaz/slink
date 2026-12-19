import { expect, test } from './fixtures/auth.fixture';
import { render } from './helpers/ssr';
import { CollectionsPage } from './pages/CollectionsPage';
import { ExplorePage } from './pages/ExplorePage';

test.use({ javaScriptEnabled: false });

test('shows Explore thumbnails and collection titles before hydration', async ({
  actor,
  api,
  page,
  explorePage,
}) => {
  const uploader = await actor('render');
  const image = await uploader.content.uploadImage({ isPublic: true });
  const name = `Visible ${Date.now()}`;
  await api.content.createCollection({ name });

  const { displayName } = (await uploader.users.getMe()).data;
  await render(
    page,
    `${ExplorePage.URL}?search=${encodeURIComponent(displayName)}&searchBy=user`,
  );
  const thumbnail = explorePage.mediaFor(image);
  await expect.soft(thumbnail).toBeVisible();
  await expect.soft(thumbnail).toBeInViewport();
  await expect(thumbnail).toHaveJSProperty('complete', true);
  expect(
    await thumbnail.evaluate((node: HTMLImageElement) => node.naturalWidth),
  ).toBeGreaterThan(0);

  await render(page, CollectionsPage.URL);
  const title = page.getByRole('heading', { name, level: 3, exact: true });
  await expect(title).toBeVisible();
  await expect(title).toBeInViewport();
});
