import { untrack } from 'svelte';

import { goto } from '$app/navigation';
import { match } from '$app/paths';
import { navigating, page } from '$app/state';

export class Link {
  private writing?: Promise<void>;

  get post() {
    return new URLSearchParams(window.location.search).get('post');
  }

  get pending() {
    return this.writing !== undefined;
  }

  write(id?: string) {
    const route = untrack(() => page.url.href);
    const current = () => this.writing === writing && page.url.href === route;
    const writing: Promise<void> = (this.writing ?? Promise.resolve())
      .then(() => {
        if (current()) return this.apply(id, current);
      })
      .catch(() => undefined)
      .finally(() => {
        if (this.writing === writing) this.cancel();
      });
    this.writing = writing;
    return writing;
  }

  cancel() {
    this.writing = undefined;
  }

  private async apply(id: string | undefined, current: () => boolean) {
    const href = window.location.href;
    const url = new URL(href);
    const params = url.searchParams;
    if (id) {
      if (params.get('post') === id) return;
      params.set('post', id);
    } else {
      if (!params.has('post') && !params.has('comment')) return;
      params.delete('post');
    }
    params.delete('comment');
    await match(url);
    await navigating.complete?.catch(() => undefined);
    if (!current() || window.location.href !== href) return;
    return goto(url, { shallow: true, replace: true, state: page.state });
  }
}
