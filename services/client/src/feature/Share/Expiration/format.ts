import {
  daysUntil,
  narrowFromDays,
  relativeFromDays,
} from '#lib/utils/date.svelte.js';

export const presets = [1, 7, 30] as const;

export type Description =
  | { kind: 'expired' }
  | { kind: 'today' }
  | { kind: 'in-future'; phrase: string };

export type Abbreviation =
  { kind: 'expired' } | { kind: 'today' } | { kind: 'unit'; label: string };

export function preset(value: Date | null): number | null {
  if (value === null) return null;
  const days = daysUntil(value);
  return presets.find((preset) => preset === days) ?? null;
}

export function describe(value: Date | null): Description | null {
  if (value === null) return null;
  const days = daysUntil(value);
  if (days < 0) return { kind: 'expired' };
  if (days === 0) return { kind: 'today' };
  return { kind: 'in-future', phrase: relativeFromDays(days) };
}

export function abbreviate(value: Date | null): Abbreviation | null {
  if (value === null) return null;
  const days = daysUntil(value);
  if (days < 0) return { kind: 'expired' };
  if (days === 0) return { kind: 'today' };
  return { kind: 'unit', label: narrowFromDays(days) };
}

export function timestamp(value: Date | null): number | null {
  if (value === null) return null;
  return Math.floor(value.getTime() / 1000);
}
