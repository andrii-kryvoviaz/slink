import type { Moment } from '@slink/api/Response/Common/Fields';

import {
  daysUntil,
  formatDate,
  getLocale,
  hoursUntil,
  instant,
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

export function isShareExpired(
  expiresAt: Moment | null,
  isExpired: boolean,
  now: Date = minuteClock.now,
): boolean {
  if (isExpired) return true;
  if (expiresAt === null) return false;

  return expiresAt.timestamp * 1000 < now.getTime();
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
  expiresAt: Moment | null,
  isExpired: boolean,
): ExpiryDecision | null {
  if (expiresAt === null) return null;

  const now = minuteClock.now;
  const expiry = instant(expiresAt);
  const expired = isShareExpired(expiresAt, isExpired, now);
  const hours = hoursUntil(expiry, now);
  const days = daysUntil(expiry, now);
  const tone = toneOf(expired, hours, days);

  return {
    expired,
    tone,
    narrow: narrowOf(tone, hours, days),
    longDate: new Intl.DateTimeFormat(getLocale(), {
      dateStyle: 'long',
    }).format(expiry),
    relative: formatDate(expiry),
  };
}
