import { type RequestEvent, error, redirect } from '@sveltejs/kit';

import { isAdmin } from '@slink/lib/auth/utils';

import type { Guard } from './guard';

export const signed = {
  allows: ({ locals }: RequestEvent) => locals.user !== null,
  deny: ({ locals }: RequestEvent) => locals.gateway.redirect(),
} satisfies Guard;

export const guest = {
  allows: ({ locals }: RequestEvent) => locals.user === null,
  deny: () => redirect(302, '/profile'),
} satisfies Guard;

export const admin = {
  allows: ({ locals }: RequestEvent) => isAdmin(locals.user),
  deny: () => error(404),
} satisfies Guard;
