import { error } from '@sveltejs/kit';

import { API_URL } from '$app/env/private';

import type { Format } from '@slink/lib/settings/Type/MediaFormat';
import * as formats from '@slink/lib/settings/formats';

type Prefix = 'i' | 'v';

export async function resolve(
  prefix: Prefix,
  code: string,
  fetch: typeof globalThis.fetch,
): Promise<string> {
  const apiUrl = API_URL || 'http://localhost:8080';
  const response = await fetch(
    `${apiUrl}/${prefix}/${encodeURIComponent(code)}`,
    { redirect: 'manual' },
  );

  if (response.status !== 302 && response.status !== 301) {
    error(response.status);
  }

  const location = response.headers.get(/* @wc-ignore */ 'Location');
  if (!location) {
    error(502);
  }

  return location;
}

export function absolute(origin: string, location: string): string {
  if (location.startsWith('/')) {
    return `${origin}${location}`;
  }

  return location;
}

export function video(origin: string, location: string, known: Format[]) {
  const { pathname, search } = new URL(location, origin);
  const [, file, id, extension = ''] =
    pathname.match(/\/(?:image|media)\/(([^./]+)\.(\w+))$/) ?? [];

  if (!formats.find(formats.of(known, 'video'), extension)) {
    return null;
  }

  return { id, file, search };
}
