import { ApiClient } from '@slink/api';

import type {
  CreateTagRequest,
  TagListRequest,
} from '@slink/api/Resources/TagResource';
import type { Tag } from '@slink/api/Response/Tag/TagResponse';

import { signal } from '@slink/lib/state';
import { Scoped } from '@slink/lib/state/entity/scoped';
import { writer } from '@slink/lib/state/entity/writer.svelte';

const limits = { search: 50 } as const;

export class Tags extends Scoped<Tag> {
  private readonly lifetime = signal();
  private readonly commands = writer(this);

  get active() {
    return this.commands.active;
  }
  pending(id: string) {
    return super.pending(id) || this.commands.pending(id);
  }
  readonly create = async (input: CreateTagRequest): Promise<Tag> => {
    this.lifetime.throwIfAborted();
    const { id } = await ApiClient.tag.create(input);
    this.lifetime.throwIfAborted();
    const value = await ApiClient.tag.getById(id);
    this.lifetime.throwIfAborted();
    return value;
  };
  readonly search = async (
    searchTerm: string,
    options: Pick<TagListRequest, 'includeChildren'> = {},
  ): Promise<Tag[]> => {
    this.lifetime.throwIfAborted();
    const { data } = await ApiClient.tag.getList({
      searchTerm,
      limit: limits.search,
      orderBy: 'path',
      order: 'asc',
      ...options,
    });
    this.lifetime.throwIfAborted();
    return data;
  };
  readonly move = (id: string, parent: string | null): Promise<Tag> =>
    this.commands.run([id], async () => {
      await ApiClient.tag.moveTag({ id, newParentId: parent });
      this.lifetime.throwIfAborted();
      const value = await ApiClient.tag.getById(id);
      this.lifetime.throwIfAborted();
      return { value, changes: [{ kind: 'patch', id, value }] };
    });
  readonly erase = (id: string): Promise<void> =>
    this.commands.run([id], async () => {
      await ApiClient.tag.deleteTag(id);
      return { value: undefined, changes: [{ kind: 'remove', id }] };
    });
}
