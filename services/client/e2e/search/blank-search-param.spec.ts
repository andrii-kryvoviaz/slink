import { expect, test } from '@e2e/fixtures/auth.fixture';
import { initial } from '@e2e/helpers/ssr';

const BLANK_SEARCH_VALUES = ['', '%20%20'];
const VISIBLE_TIMEOUT = 15000;

test.describe('Blank search param', () => {
  for (const section of ['collections', 'tags'] as const) {
    test(`opening /${section} from the sidebar clears an active URL search`, async ({
      api,
      page,
    }) => {
      const name = `Visible${Date.now()}`;
      if (section === 'collections') {
        await api.content.createCollection({ name });
      } else {
        await api.content.createTag(name);
      }

      const path = `/${section}`;
      const input = page.getByPlaceholder(`Search ${section}...`);
      const row = page.getByText(name, { exact: true });
      await initial(page, `${path}?search=Missing`, `/api${path}`);
      await expect(input).toHaveValue('Missing');
      await expect(row).toHaveCount(0);
      const origin = await page.evaluate(() => performance.timeOrigin);

      await page.locator(`a[href="${path}"]:visible`).first().click();
      await expect(page).toHaveURL(path);
      expect(await page.evaluate(() => performance.timeOrigin)).toBe(origin);
      await expect(input).toHaveValue('');
      await expect(row).toBeVisible();
    });
  }

  test('a blank search param on /history still lists the seeded upload', async ({
    page,
    historyPage,
    api,
  }) => {
    const imageId = await api.content.uploadImage();

    for (const blank of BLANK_SEARCH_VALUES) {
      await page.goto(`/history?search=${blank}`);

      await expect(historyPage.infoLink(imageId)).toBeVisible({
        timeout: VISIBLE_TIMEOUT,
      });
      await expect(
        page.getByRole('heading', { name: 'No uploads yet' }),
      ).toHaveCount(0);
    }
  });

  for (const section of ['collections', 'tags'] as const) {
    test(`a blank search param on /${section} still lists the seeded row`, async ({
      page,
      api,
    }) => {
      const name = `Blank${Date.now()}`;
      if (section === 'collections') {
        await api.content.createCollection({ name });
      } else {
        await api.content.createTag(name);
      }

      for (const blank of BLANK_SEARCH_VALUES) {
        await page.goto(`/${section}?search=${blank}`);

        await expect(page.getByText(name, { exact: true })).toBeVisible({
          timeout: VISIBLE_TIMEOUT,
        });
      }
    });
  }
});
