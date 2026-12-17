import { ApiClient } from '@slink/api';

import type { CollectionResponse } from '@slink/api/Response';

import { signal, use } from '@slink/lib/state';
import { type Options, search } from '@slink/lib/state/core/search.svelte';
import { action } from '@slink/lib/state/entity/action';
import { Scoped } from '@slink/lib/state/entity/scoped';
import { Shares } from '@slink/lib/state/shares.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

const timing = { minimum: 300 } as const;
const limits = { search: 50 } as const;

export class Collections extends Scoped<CollectionResponse> {
  query(term: () => string | null, options?: Options) {
    return search(term, this.search, options);
  }

  item(id: () => string) {
    const run = action(id);
    const pending = () => this.pending(id());
    return {
      get pending() {
        return pending();
      },
      remove: (images: boolean) =>
        run(
          (id) => this.erase(id, images),
          () => toast.error(messages.collection.failedToDelete),
        ),
      rename: (fields: Parameters<typeof ApiClient.collection.update>[1]) =>
        this.update(id(), fields),
    };
  }
  private readonly signal = signal();
  private readonly shares = use(Shares);
  readonly create = async (
    input: Parameters<typeof ApiClient.collection.create>[0],
  ): Promise<CollectionResponse> => {
    this.signal.throwIfAborted();
    const value = await ApiClient.collection.create(input);
    this.signal.throwIfAborted();
    return value;
  };
  readonly search = async (term: string): Promise<CollectionResponse[]> => {
    this.signal.throwIfAborted();
    const { data } = await ApiClient.collection.getList(
      limits.search,
      undefined,
      term,
    );
    this.signal.throwIfAborted();
    return data;
  };
  readonly details = async (id: string): Promise<CollectionResponse> => {
    this.signal.throwIfAborted();
    const value = await ApiClient.collection.getById(id);
    this.signal.throwIfAborted();
    return value;
  };
  readonly share = (id: string) => this.shares.issue({ collectionId: id });
  readonly detach = async (id: string, item: string): Promise<void> => {
    this.signal.throwIfAborted();
    await ApiClient.collection.removeItem(id, item);
    this.signal.throwIfAborted();
  };
  update(
    id: string,
    fields: Parameters<typeof ApiClient.collection.update>[1],
  ) {
    return this.commands.run([id], async () => ({
      value: undefined,
      changes: [
        {
          kind: 'patch',
          id,
          value: await ApiClient.collection.update(id, fields),
        },
      ],
    }));
  }
  erase(id: string, images: boolean) {
    return this.commands.run(
      [id],
      async () => {
        await ApiClient.collection.remove(id, images);
        return { value: undefined, changes: [{ kind: 'remove', id }] };
      },
      timing.minimum,
    );
  }
}
