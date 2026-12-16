import { onDestroy } from 'svelte';

import { browser } from '$app/env';

import { use } from '@slink/lib/state';
import { resource } from '@slink/lib/state/core/resource.svelte';
import { Tags } from '@slink/lib/state/entity';

export class TagListState {
  private readonly catalog = use(Tags);
  private search = $state<string | null>(null);
  private readonly listing = resource(
    () => this.search,
    async (_signal, search) => {
      if (search === null) return [];
      return this.catalog.search(search, {
        includeChildren: true,
      });
    },
  );
  private constructor() {
    onDestroy(() => this.listing.stop());
  }
  static create() {
    if (!browser) return null;
    return new TagListState();
  }
  async load(search?: string) {
    this.search = search ?? '';
    await this.listing.run();
  }
  get tags() {
    return this.listing.value ?? [];
  }
  get isLoading() {
    return this.listing.pending;
  }
  get error() {
    return this.listing.error;
  }
  get hasError() {
    return this.listing.failed;
  }
}
