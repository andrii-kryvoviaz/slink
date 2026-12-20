import type { Guard } from './guard';
import * as guards from './guards';

export type Policy = readonly Guard[];

export const policies = {
  open: [],
  guest: [guards.guest],
  signed: [guards.signed],
  admin: [guards.signed, guards.admin],
} as const satisfies Record<string, Policy>;
