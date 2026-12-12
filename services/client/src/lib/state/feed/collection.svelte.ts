import { ApiClient } from '@slink/api';

import { SvelteSet } from 'svelte/reactivity';

import type { CollectionItem, CollectionResponse } from '@slink/api/Response';

import { unavailable } from '@slink/lib/state/core/access';
import type { Feed, Initial } from '@slink/lib/state/core/feed/Feed.svelte';
import { Resource } from '@slink/lib/state/core/resource.svelte';

import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';

export type Input = Initial<
  CollectionItem,
  { collectionId: string; collection: CollectionResponse | null }
>;

type Field = 'name' | 'description';

export class Collection {
  private readonly id: string;
  private readonly feed: Feed<CollectionItem, string>;
  private readonly details: Resource<CollectionResponse>;
  private edits = $state.raw<Partial<CollectionResponse>>({});

  readonly removing = new SvelteSet<string>();
  readonly saving = $state({ name: false, description: false });

  readonly current = $derived.by(() => {
    const value = this.details.value;
    if (!value) return null;
    return { ...value, ...this.edits };
  });

  constructor(data: Input, feed: Feed<CollectionItem, string>) {
    this.id = data.collectionId;
    this.feed = feed;
    this.details = new Resource(
      () => ApiClient.collection.getById(data.collectionId),
      data.collection ?? undefined,
    );
  }

  get unavailable() {
    return unavailable(this.details.error ?? this.feed.status.error);
  }

  async remove(itemId: string) {
    this.removing.add(itemId);
    try {
      await ApiClient.collection.removeItem(this.id, itemId);
      this.feed.remove([itemId]);
    } finally {
      this.removing.delete(itemId);
    }
  }

  clearSharing() {
    this.edits = { ...this.edits, sharing: undefined };
  }

  async save(field: Field, value: string) {
    this.saving[field] = true;
    try {
      const updated = await ApiClient.collection.update(this.id, {
        [field]: value,
      });
      this.edits = { ...this.edits, ...updated };
    } catch (error) {
      printErrorsAsToastMessage(error instanceof Error ? error : undefined);
    } finally {
      this.saving[field] = false;
    }
  }
}
