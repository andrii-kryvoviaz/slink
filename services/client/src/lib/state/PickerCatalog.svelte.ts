import { onDestroy } from 'svelte';

import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';

import type { Tag } from '@slink/api/Resources/TagResource';
import type { CollectionResponse } from '@slink/api/Response';

import { use } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { resource } from '@slink/lib/state/core/resource.svelte';
import { Collections, Tags } from '@slink/lib/state/entity';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';
import { debounce } from '@slink/lib/utils/time/debounce';

export interface PickerCatalogDeps<TItem extends { id: string }> {
  fetch: (searchTerm: string) => Promise<TItem[]>;
  create: (name: string) => Promise<TItem>;
  onLoadError: () => void;
}

const timing = { search: 300 } as const;

export class PickerCatalog<TItem extends { id: string }> {
  private term = $state('');
  private waiting = $state(false);
  private readonly known = new Map<string, TItem>();
  private added = $state.raw<TItem[]>([]);
  private readonly listing;
  private readonly results;
  private readonly creating;
  private readonly delayed;

  constructor(deps: PickerCatalogDeps<TItem>) {
    const fetch = async (signal: AbortSignal, term: string) => {
      try {
        const items = await deps.fetch(term);
        if (!signal.aborted)
          for (const item of items) this.known.set(item.id, item);
        return items;
      } catch (cause) {
        if (!signal.aborted) deps.onLoadError();
        throw cause;
      }
    };
    this.listing = resource(
      () => undefined,
      (signal) => fetch(signal, ''),
    );
    this.results = resource(
      () => undefined,
      (signal) => fetch(signal, this.term),
      new Array<TItem>(),
    );
    this.creating = mutation(
      (_signal: AbortSignal, name: string) => deps.create(name),
      {
        success: (item) => this.addItem(item),
      },
    );
    this.delayed = debounce(() => {
      this.waiting = false;
      void this.results.run();
    }, timing.search);
    onDestroy(() => {
      this.delayed.cancel();
      this.listing.stop();
      this.results.stop();
    });
  }

  get items() {
    let rows = this.listing.value ?? [];
    if (this.term) rows = this.results.value ?? [];
    return [
      ...this.added,
      ...rows.filter((row) => !this.added.some(({ id }) => id === row.id)),
    ];
  }
  get isLoading() {
    return this.waiting || this.listing.pending || this.results.pending;
  }
  get isLoaded() {
    return this.listing.ready;
  }
  async load() {
    this.search('');
    if (!this.listing.ready) await this.listing.run();
  }
  search(term: string) {
    const next = term.trim();
    if (next === this.term) return;
    this.results.stop();
    this.delayed.cancel();
    this.term = next;
    this.waiting = Boolean(next);
    if (next) this.delayed();
  }
  resolve(ids: string[]): TItem[] {
    return ids.flatMap((id) => this.known.get(id) ?? []);
  }
  create(name: string): Promise<TItem> {
    return this.creating(name);
  }
  addItem(item: TItem) {
    this.known.set(item.id, item);
    this.added = [item, ...this.added.filter(({ id }) => id !== item.id)];
  }
  protected invalidate() {
    this.listing.reset();
  }
  reset() {
    this.search('');
    this.listing.reset();
    this.results.reset();
    this.known.clear();
    this.added = [];
  }
}

export function createTagCatalog(): PickerCatalog<Tag> {
  const tags = use(Tags);
  return new PickerCatalog<Tag>({
    fetch: tags.search,
    create: (name) => tags.create({ name }),
    onLoadError: () => toast.error(messages.tag.failedToLoad),
  });
}

export function createCollectionCatalog(): PickerCatalog<CollectionResponse> {
  const collections = use(Collections);
  return new PickerCatalog<CollectionResponse>({
    fetch: collections.search,
    create: (name) => collections.create({ name }),
    onLoadError: () => toast.error(messages.collection.failedToLoad),
  });
}
