import { expect, test } from './fixtures/auth.fixture';
import { render } from './helpers/ssr';
import { CollectionsPage } from './pages/CollectionsPage';
import { ExplorePage } from './pages/ExplorePage';

test.use({ javaScriptEnabled: false });

test(
  'shows Explore thumbnails and collection titles before hydration',
  { tag: '@serial' },
  async ({ api, page, explorePage }) => {
    const image = await api.content.uploadImage({ isPublic: true });
    const name = `Visible ${Date.now()}`;
    await api.content.createCollection({ name });

    await render(page, ExplorePage.URL);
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
  },
);
