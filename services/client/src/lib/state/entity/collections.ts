import { ApiClient } from '@slink/api';

import type { CollectionResponse } from '@slink/api/Response';

import { signal } from '@slink/lib/state';
import { Scoped } from '@slink/lib/state/entity/scoped';
import { writer } from '@slink/lib/state/entity/writer.svelte';

const timing = { minimum: 300 } as const;
const limits = { search: 50 } as const;

export class Collections extends Scoped<CollectionResponse> {
  private readonly lifetime = signal();
  private readonly commands = writer(this);
  readonly create = async (
    input: Parameters<typeof ApiClient.collection.create>[0],
  ): Promise<CollectionResponse> => {
    this.lifetime.throwIfAborted();
    const value = await ApiClient.collection.create(input);
    this.lifetime.throwIfAborted();
    return value;
  };
  readonly search = async (term: string): Promise<CollectionResponse[]> => {
    this.lifetime.throwIfAborted();
    const { data } = await ApiClient.collection.getList(
      limits.search,
      undefined,
      term,
    );
    this.lifetime.throwIfAborted();
    return data;
  };
  readonly details = async (id: string): Promise<CollectionResponse> => {
    this.lifetime.throwIfAborted();
    const value = await ApiClient.collection.getById(id);
    this.lifetime.throwIfAborted();
    return value;
  };
  readonly share = async (id: string) => {
    this.lifetime.throwIfAborted();
    const value = await ApiClient.collection.share(id);
    this.lifetime.throwIfAborted();
    return value;
  };
  readonly detach = async (id: string, item: string): Promise<void> => {
    this.lifetime.throwIfAborted();
    await ApiClient.collection.removeItem(id, item);
    this.lifetime.throwIfAborted();
  };
  get active() {
    return this.commands.active;
  }
  pending(id: string) {
    return super.pending(id) || this.commands.pending(id);
  }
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
