import type { CollectionItem, CollectionResponse } from '@slink/api/Response';

import { signal, use } from '@slink/lib/state';
import { unavailable } from '@slink/lib/state/core/access';
import type { Feed, Initial } from '@slink/lib/state/core/feed/Feed.svelte';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { key, success } from '@slink/lib/state/core/operation';
import {
  type Read,
  all,
  resource,
} from '@slink/lib/state/core/resource.svelte';
import { Collections, Images } from '@slink/lib/state/entity';
import { Query } from '@slink/lib/state/entity/query';

import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';

export type Input = Initial<
  CollectionItem,
  { collectionId: string; collection: CollectionResponse | null }
>;

type Field = 'name' | 'description';

export class Collection {
  private readonly id: string;
  private readonly feed: Feed<CollectionItem, string>;
  private readonly details: Read<CollectionResponse>;

  private readonly shared = use(Collections);
  private readonly images = use(Images);
  private readonly signal = signal();
  private readonly pending = $state<Record<Field, number>>({
    name: 0,
    description: 0,
  });
  private readonly query: Query<CollectionResponse>;
  private readonly drop = mutation(async ({ id: itemId }: { id: string }) => {
    const row = this.feed.get(itemId);
    const collection = this.current;
    if (row?.itemType === 'image' && collection)
      await this.images.collection(itemId, collection, false);
    else await this.shared.detach(this.id, itemId);
  }).pipe(
    key(({ id }) => id),
    success((_, { id }) => this.feed.remove([id])),
  );
  readonly removing = { has: (id: string) => this.drop.has(id) };
  readonly saving = $derived({
    name: this.pending.name > 0,
    description: this.pending.description > 0,
  });

  readonly current = $derived.by(() => {
    const value = this.details.value;
    if (!value) return null;
    return this.shared.view(this.id, value) ?? null;
  });

  readonly status = $derived.by(() => all([this.details, ...this.feed.shown]));

  constructor(data: Input, feed: Feed<CollectionItem, string>) {
    this.id = data.collectionId;
    this.feed = feed;
    this.query = new Query(this.shared, () => this.id);
    if (data.collection) this.query.merge(this.id, data.collection);
    this.details = resource(
      () => this.id,
      (signal, id) =>
        this.query
          .run(async () => {
            const value = await this.shared.details(id);
            signal.throwIfAborted();
            return { data: [value], value };
          })
          .then(({ value }) => value),
      data.collection ?? undefined,
    );
  }

  get failed() {
    return this.details.failed && !this.current;
  }

  get unavailable() {
    return [this.details, ...this.feed.shown].some((read) =>
      unavailable(read.error),
    );
  }

  async remove(itemId: string) {
    if (this.drop.has(itemId)) return;
    try {
      await this.drop({ id: itemId });
    } catch (error) {
      if (!this.signal.aborted)
        printErrorsAsToastMessage(
          error instanceof Error ? error : new Error(String(error)),
        );
    }
  }

  async save(field: Field, value: string) {
    this.pending[field]++;
    try {
      await this.shared.update(this.id, { [field]: value });
    } catch (error) {
      if (!this.signal.aborted)
        printErrorsAsToastMessage(
          error instanceof Error ? error : new Error(String(error)),
        );
    } finally {
      this.pending[field]--;
    }
  }
}
