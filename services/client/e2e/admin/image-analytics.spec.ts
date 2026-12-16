import { expect, test } from '@e2e/fixtures/auth.fixture';

const API_URL = process.env.E2E_API_URL ?? 'http://localhost:8180';

const DAY = 86_400_000;

const weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as const;

type Interval =
  | 'today'
  | 'current_week'
  | 'last_week'
  | 'last_7_days'
  | 'current_month'
  | 'last_month'
  | 'last_30_days'
  | 'current_year'
  | 'all_time';

type Bounds = { first: string; last?: string };
type Expected = Omit<Bounds, 'first'> & {
  first: Bounds['first'] | ReturnType<typeof expect.stringMatching>;
};

type Point = { date: string; count: number };

function ordinal(day: number): string {
  if (day % 100 >= 11 && day % 100 <= 13) {
    return `${day}th`;
  }

  const suffixes: Record<number, string> = { 1: 'st', 2: 'nd', 3: 'rd' };

  return `${day}${suffixes[day % 10] ?? 'th'}`;
}

function label(time: number): string {
  const date = new Date(time);

  return `${weekdays[date.getUTCDay()]} ${ordinal(date.getUTCDate())}`;
}

function expectedBounds(today: number): Record<Interval, Expected> {
  const monday = today - ((new Date(today).getUTCDay() + 6) % 7) * DAY;
  const year = new Date(today).getUTCFullYear();
  const month = new Date(today).getUTCMonth();

  return {
    today: { first: '00:00' },
    current_week: { first: label(monday), last: label(monday + 6 * DAY) },
    last_week: { first: label(monday - 7 * DAY), last: label(monday - DAY) },
    last_7_days: { first: label(today - 7 * DAY), last: label(today) },
    current_month: {
      first: label(Date.UTC(year, month, 1)),
      last: label(Date.UTC(year, month + 1, 0)),
    },
    last_month: {
      first: label(Date.UTC(year, month - 1, 1)),
      last: label(Date.UTC(year, month, 0)),
    },
    last_30_days: { first: label(today - 30 * DAY), last: label(today) },
    current_year: { first: 'Jan', last: 'Dec' },
    all_time: { first: expect.stringMatching(/./) },
  };
}

test.describe('Admin image analytics', () => {
  test('upload analytics settles after the initial load, interval changes and refresh', async ({
    page,
  }) => {
    const intervals: string[] = [];
    await page.route('**/api/analytics/image?*', async (route) => {
      intervals.push(
        new URL(route.request().url()).searchParams.get('dateInterval') ?? '',
      );
      await route.fulfill({
        json: {
          data: [],
          availableIntervals: { current_year: 'Current Year', today: 'Today' },
        },
      });
    });

    await page.goto('/admin/dashboard');
    const card = page.getByText('Uploads', { exact: true }).locator('../..');
    const empty = card.getByRole('heading', { name: 'No uploads yet' });
    await expect(empty).toBeVisible();
    expect(intervals).toEqual(['current_year']);

    const changed = page.waitForResponse(
      '**/api/analytics/image?dateInterval=today',
    );
    await card.locator('[data-slot="select-trigger"]').click();
    await page.getByRole('option', { name: 'Today', exact: true }).click();
    await changed;
    await expect(empty).toBeVisible();
    expect(intervals).toEqual(['current_year', 'today']);

    const refreshed = page.waitForResponse(
      '**/api/analytics/image?dateInterval=today',
    );
    await card.locator('button[data-button-root]').click();
    await refreshed;
    await expect(empty).toBeVisible();
    expect(intervals).toEqual(['current_year', 'today', 'today']);
  });

  for (const area of [
    { name: 'user', heading: 'Users', endpoint: '**/api/analytics/user*' },
    { name: 'image', heading: 'Uploads', endpoint: '**/api/analytics/image?*' },
  ] as const) {
    test(`retains ${area.name} analytics while refreshing`, async ({
      page,
      api,
    }) => {
      await api.content.uploadImage();
      const release = Promise.withResolvers<void>();
      let entered = false;
      try {
        const initial = page.waitForResponse(area.endpoint);
        await page.goto('/admin/dashboard');
        const response = await initial;
        await response.finished();
        const body = await response.json();
        const card = page
          .locator('p')
          .filter({ hasText: new RegExp(`^${area.heading}$`) })
          .locator('../..');
        const chart = card.locator('.apexcharts-svg');
        await expect(chart).toBeVisible();
        if (area.name === 'user') {
          const counts = Object.values(body.data).filter(
            (value): value is number => typeof value === 'number',
          );
          const total = counts.reduce((sum, value) => sum + value, 0);
          expect(total).toBeGreaterThan(0);
          let expected = `${total} Users`;
          if (total === 1) expected = '1 User';
          await expect
            .poll(async () =>
              (await chart.locator('text').allTextContents()).map((text) =>
                text.trim(),
              ),
            )
            .toContain(expected);
        } else
          await expect(
            card.locator('[data-slot="select-trigger"]'),
          ).toBeVisible();
        const labels = chart.locator('text');
        await expect
          .poll(async () => (await labels.allTextContents()).length)
          .toBeGreaterThan(0);
        const content = await labels.allTextContents();
        await page.route(area.endpoint, async (route) => {
          const response = await route.fetch();
          entered = true;
          await release.promise;
          await route.fulfill({ response });
        });
        await card
          .locator('button[data-button-root]')
          .click({ force: true, noWaitAfter: true });
        await expect.poll(() => entered).toBe(true);
        await page.evaluate(
          () =>
            new Promise<void>((resolve) =>
              requestAnimationFrame(() =>
                requestAnimationFrame(() => resolve()),
              ),
            ),
        );
        await expect(labels).toHaveText(content);
        if (area.name === 'image')
          await expect(
            card.locator('[data-slot="select-trigger"]'),
          ).toBeVisible();
      } finally {
        release.resolve();
      }
    });
  }

  test('every upload interval returns the full calendar range', async ({
    api,
  }) => {
    const imageId = await api.content.uploadImage();
    const { data: image } = (await api.content.getImage(imageId)) as {
      data: { data: { createdAt: string } };
    };
    const bounds = expectedBounds(
      Date.parse(`${image.data.createdAt.slice(0, 10)}T00:00:00Z`),
    );

    const actual: Record<string, Bounds & { status: number }> = {};

    for (const interval of Object.keys(bounds)) {
      const response = await fetch(
        `${API_URL}/api/analytics/image?dateInterval=${interval}`,
        { headers: { Authorization: `Bearer ${api.token}` } },
      );
      const body = (await response.json()) as { data?: Point[] };
      const data = body.data ?? [];

      actual[interval] = {
        status: response.status,
        first: data.at(0)?.date ?? '',
        last: data.at(-1)?.date,
      };
    }

    const expected = Object.fromEntries(
      Object.entries(bounds).map(([interval, range]) => [
        interval,
        { status: 200, ...range },
      ]),
    );

    expect(actual).toMatchObject(expected);
  });
});
