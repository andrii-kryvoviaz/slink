import { expect, test } from '@e2e/fixtures/auth.fixture';
import { Locale } from '@e2e/helpers/Locale';
import { unique } from '@e2e/helpers/accounts';
import { provisionUser } from '@e2e/helpers/provisioning';
import { signInContext } from '@e2e/helpers/session';

const limits = { rounds: 12 } as const;

test('concurrent server renders keep bookmark data and date locales separate', async ({
  browser,
  actor,
}) => {
  const owner = await actor('isolation');
  const images = await Promise.all([
    owner.content.uploadImage({ isPublic: true }),
    owner.content.uploadImage({ isPublic: true }),
  ]);
  const sessions = await Promise.all(
    (['en', 'de'] as const).map(async (locale, index) => {
      const account = unique(`isolation-${locale}`);
      const api = await provisionUser(account);
      const context = await signInContext(browser, account);
      const page = await context.newPage();
      await new Locale(page, api).set(locale);
      await api.content.bookmarkImage(images[index]);
      return {
        context,
        locale,
        image: images[index],
        other: images[1 - index],
      };
    }),
  );

  try {
    for (let round = 0; round < limits.rounds; round++) {
      await Promise.all(
        sessions.map(async ({ context, locale, image, other }) => {
          const response = await context.request.get('/bookmarks');
          expect(response.ok()).toBe(true);
          const html = await response.text();
          expect(html).toContain(image);
          expect(html).not.toContain(other);
          const saved = html.match(/formattedDate:"(\d{4}-\d{2}-\d{2})/);
          expect(saved).not.toBeNull();
          const date = new Intl.DateTimeFormat(locale, {
            month: 'short',
            day: 'numeric',
            timeZone: 'UTC',
          }).format(new Date(`${saved![1]}T12:00:00Z`));
          const labels = Array.from(
            html.matchAll(/aria-label="([^"]+)"/g),
            (match) => match[1],
          );
          expect(labels).toContainEqual(
            expect.stringMatching(
              new RegExp(`${date.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}$`),
            ),
          );
        }),
      );
    }
  } finally {
    await Promise.all(sessions.map(({ context }) => context.close()));
  }
});
