import {
  type DayKind,
  dayKind,
  formatShortDate,
  minuteClock,
} from '#lib/utils/date.svelte.js';

import { localize } from '@slink/lib/utils/i18n';

const headings = {
  today: () => localize('Today'),
  yesterday: () => localize('Yesterday'),
  earlier: formatShortDate,
} satisfies Record<DayKind, (day: Date) => string>;

export function heading(day: Date) {
  return headings[dayKind(day, minuteClock.now)](day);
}
