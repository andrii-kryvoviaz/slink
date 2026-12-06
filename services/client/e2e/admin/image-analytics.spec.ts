import { expect, test } from '../fixtures/auth.fixture';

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

function expectedBounds(today: number): Record<Interval, Bounds> {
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
