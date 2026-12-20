import {
  daysUntil,
  formatDate,
  getLocale,
  hoursUntil,
  minuteClock,
  narrowFromDays,
  narrowUnit,
} from '@slink/lib/utils/date.svelte';

import { getExpiredLabel } from './expiry.language';

export type ExpiryTone = 'info' | 'warning' | 'destructive';

export interface ExpiryDecision {
  expired: boolean;
  tone: ExpiryTone;
  narrow: string;
  longDate: string;
  relative: string;
}

function date(value: Date | string) {
  return typeof value === 'string' ? new Date(value) : value;
}

export function isShareExpired(
  expiresAt: Date | string | null,
  isExpired: boolean,
  now: Date = minuteClock.now,
): boolean {
  if (isExpired) return true;
  if (expiresAt === null) return false;

  return date(expiresAt).getTime() < now.getTime();
}

const toneOf = (expired: boolean, hours: number, days: number): ExpiryTone => {
  if (expired) return 'destructive';
  if (hours < 24 || days <= 1) return 'warning';
  return 'info';
};

const narrowOf = (tone: ExpiryTone, hours: number, days: number): string => {
  if (tone === 'destructive') return getExpiredLabel();
  if (hours < 24 || days < 1) return narrowUnit(hours, 'hour');
  return narrowFromDays(days);
};

export function expiryDecision(
  expiresAt: Date | string | null,
  isExpired: boolean,
): ExpiryDecision | null {
  if (expiresAt === null) return null;

  const now = minuteClock.now;
  const expiry = date(expiresAt);
  const expired = isShareExpired(expiry, isExpired, now);
  const hours = hoursUntil(expiresAt, now);
  const days = daysUntil(expiresAt, now);
  const tone = toneOf(expired, hours, days);

  return {
    expired,
    tone,
    narrow: narrowOf(tone, hours, days),
    longDate: new Intl.DateTimeFormat(getLocale(), {
      dateStyle: 'long',
    }).format(expiry),
    relative: formatDate(expiresAt),
  };
}
