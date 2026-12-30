import { expect, test } from '@e2e/fixtures/auth.fixture';
import { live } from '@e2e/helpers/ssr';
import { SharesPage } from '@e2e/pages/SharesPage';

const options = ['Усі типи', 'Зображення', 'Колекції', 'Відео'];

test.describe('Type filter of My Shares', { tag: '@sc-1696' }, () => {
  test.afterEach(({ localeHelper }) => localeHelper.reset());

  test('offers the video type in the language of the interface', async ({
    api,
    page,
    localeHelper,
  }) => {
    const imageId = await api.content.uploadImage({ isPublic: false });
    await api.shares.publishImageShare(imageId);
    await localeHelper.set('uk');

    const shares = new SharesPage(page);
    await shares.goto();
    await live(page);
    await shares.clickUntil(
      page.getByRole('combobox').filter({ hasText: options[0] }),
      page.getByRole('option', { name: options[0] }),
    );

    await expect(page.getByRole('option')).toHaveText(options);
  });
});
