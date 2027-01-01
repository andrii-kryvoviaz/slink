import { expect, test } from '@e2e/fixtures/auth.fixture';
import { Locale } from '@e2e/helpers/Locale';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { paused } from '@e2e/helpers/scheduler';
import { HistoryPage } from '@e2e/pages/HistoryPage';

const placeholder = 'Попередній перегляд очікується';

test.describe(
  'Placeholder of a missing poster',
  { tag: ['@serial', '@sc-2348'] },
  () => {
    test('is named in the language of the interface', async ({ signIn }) => {
      const account = unique('translated');
      const owner = await provisionUser(account);
      await paused(async () => {
        const id = await owner.content.uploadSample('frameless.mp4');
        const page = await signIn(account);
        const historyPage = new HistoryPage(page);
        await new Locale(page, owner).set('uk');

        await historyPage.useGridView();
        await page.goto(HistoryPage.URL);
        await expect(
          historyPage.cardFor(id).getByRole('img', { name: placeholder }),
        ).toBeVisible();

        await page.goto(`/info/${id}`);
        await expect(
          page.getByRole('main').getByRole('img', { name: placeholder }),
        ).toBeVisible();
      });
    });
  },
);
