import { page } from '$app/state';

import { replaceUrl } from '@slink/utils/navigation';

export interface Codec<T> {
  read(url: URL): T;
  write(url: URL, value: T): URL;
}

export function current() {
  return page.shallow?.url ?? page.url;
}

export class UrlState<T> {
  private readonly codec: Codec<T>;
  private readonly path = page.url.pathname;
  readonly current = $derived.by(() => this.codec.read(new URL(page.url.href)));

  constructor(codec: Codec<T>) {
    this.codec = codec;
  }

  async set(value: T) {
    if (page.url.pathname !== this.path) return;
    const url = new URL(page.url.href);
    const next = this.codec.write(url, value);
    if (next.href === url.href) return;
    await replaceUrl(next.pathname + next.search + next.hash, { reset: false });
  }
}
