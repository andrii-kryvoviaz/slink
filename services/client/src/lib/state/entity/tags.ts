import { ApiClient } from '@slink/api';

import type {
  CreateTagRequest,
  TagListRequest,
} from '@slink/api/Resources/TagResource';
import type { Tag } from '@slink/api/Response/Tag/TagResponse';

import { signal } from '@slink/lib/state';
import { resource } from '@slink/lib/state/core/resource.svelte';
import { type Options, search } from '@slink/lib/state/core/search.svelte';
import { Query } from '@slink/lib/state/entity/query';
import { Scoped } from '@slink/lib/state/entity/scoped';

import { same } from '@slink/utils/object/same';

const limits = { search: 50 } as const;
const timing = { minimum: 300 } as const;

export function descendants(tag: Tag): Set<string> {
  const ids = new Set([tag.id]);
  for (const child of tag.children ?? []) {
    for (const id of descendants(child)) ids.add(id);
  }
  return ids;
}

export class Tags extends Scoped<Tag> {
  private readonly signal = signal();

  query(term: () => string | null, options?: Options) {
    return search(
      term,
      options?.mode === 'picker'
        ? this.search
        : (value) => this.search(value, { includeChildren: true }),
      options,
    );
  }

  resolve(
    ids: () => readonly string[],
    initial?: Tag[],
    picked?: () => Tag[] | undefined,
  ) {
    const query = new Query(this);
    const snapshot = () => {
      const value = picked?.() ?? initial;
      if (
        value &&
        same(
          ids(),
          value.map((tag) => tag.id),
        )
      )
        return value;
    };
    if (initial !== undefined) {
      const read = query.read(true);
      query.retain(initial.map(({ id }) => id));
      for (const tag of initial) this.accept(tag.id, tag, read.at);
      read.close();
    }
    const source = resource(
      () => [...ids()],
      async (signal, keys) => {
        const response = await query.run(async () => {
          const known = snapshot();
          if (known) return { data: known };
          if (!keys.length) return { data: [] };
          const data = await ApiClient.tag.getByIds(keys);
          signal.throwIfAborted();
          return { data };
        });
        return response.data;
      },
      initial,
    );
    const apply = (values: Tag[]) => this.apply(values);
    return {
      get value() {
        const current = source.value;
        const known = snapshot();
        return apply(known ?? current ?? []).filter((tag) =>
          ids().includes(tag.id),
        );
      },
      get pending() {
        return source.pending;
      },
      get error() {
        return source.error;
      },
    };
  }
  readonly create = async (input: CreateTagRequest): Promise<Tag> => {
    this.signal.throwIfAborted();
    const { id } = await ApiClient.tag.create(input);
    this.signal.throwIfAborted();
    const value = await ApiClient.tag.getById(id);
    this.signal.throwIfAborted();
    return value;
  };
  readonly search = async (
    searchTerm: string,
    options: Pick<TagListRequest, 'includeChildren'> = {},
  ): Promise<Tag[]> => {
    this.signal.throwIfAborted();
    const { data } = await ApiClient.tag.getList({
      searchTerm,
      limit: limits.search,
      orderBy: 'path',
      order: 'asc',
      ...options,
    });
    this.signal.throwIfAborted();
    return data;
  };
  private readonly placement = this.commands.command(
    async ({ id, parent }: { id: string; parent: string | null }) => {
      await ApiClient.tag.moveTag({ id, newParentId: parent });
      this.signal.throwIfAborted();
      const value = await ApiClient.tag.getById(id);
      this.signal.throwIfAborted();
      return { value, changes: [{ kind: 'patch' as const, id, value }] };
    },
  );
  private readonly removal = this.commands.command(
    async ({ id }: { id: string }) => {
      await ApiClient.tag.deleteTag(id);
      return { value: undefined, changes: [{ kind: 'remove' as const, id }] };
    },
    { min: timing.minimum },
  );
  readonly move = (id: string, parent: string | null): Promise<Tag> =>
    this.placement({ id, parent });
  readonly erase = (id: string): Promise<void> => this.removal({ id });
}
