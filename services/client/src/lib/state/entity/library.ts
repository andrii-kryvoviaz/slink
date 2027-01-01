import { ApiClient } from '@slink/api';

import { SvelteMap, SvelteSet } from 'svelte/reactivity';

import { NotFoundException } from '@slink/api/Exceptions';
import type {
  CollectionItem,
  MediaItem,
  ResourceItem,
} from '@slink/api/Response';
import type { BatchResult } from '@slink/api/Response/Common/Batch';
import type { Tag } from '@slink/api/Response/Tag/TagResponse';

import type { License } from '@slink/lib/enum/License';
import { action } from '@slink/lib/state/entity/action';
import { Query } from '@slink/lib/state/entity/query';
import { Scoped } from '@slink/lib/state/entity/scoped';
import type { Change } from '@slink/lib/state/entity/writer.svelte';
import {
  type Changes,
  type Status,
  assignment,
  change,
} from '@slink/lib/state/selection';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import type { DeepPartial } from '@slink/utils/object/deepMerge';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

type Details = { description?: string; alt?: string };
type Assignment = Pick<ResourceItem, 'tags' | 'collections'>;
type Collection = NonNullable<Assignment['collections']>[number];
type Row = Assignment & { id: string };

function patch({ description, alt }: Details) {
  const changes: DeepPartial<MediaItem> = {};
  if (description !== undefined) changes.description = description;
  if (alt !== undefined) changes.media = { alt };
  return changes;
}

async function edit(id: string, attributes: Details) {
  await ApiClient.media.updateDetails(id, attributes);
  return single({ kind: 'patch', id, value: patch(attributes) });
}

function single(...changes: Change<ResourceItem>[]) {
  return { value: { kind: 'single' as const }, changes };
}

export class Library {
  readonly store = new Scoped<ResourceItem>();
  private readonly commands = this.store.commands;

  readonly describing = this.commands.command(
    ({ id, value }: { id: string; value: string }) =>
      edit(id, { description: value }),
  );
  readonly captioning = this.commands.command(
    ({ id, value }: { id: string; value: string }) => edit(id, { alt: value }),
  );
  readonly publicity = this.commands.command(
    async ({ id, isPublic }: { id: string; isPublic: boolean }) => {
      const { failed } = await ApiClient.feed.expose([id], isPublic);
      if (failed.length > 0) throw new NotFoundException();
      return single({
        kind: 'patch',
        id,
        value: { isPublic },
      });
    },
  );
  readonly licensing = this.commands.command(
    async ({ id, value }: { id: string; value: License }) => {
      await ApiClient.media.updateDetails(id, { license: value.id });
      return single({
        kind: 'patch',
        id,
        value: { media: { license: value } },
      });
    },
  );
  readonly removal = this.commands.command(
    async ({
      id,
      preserve,
      admin,
    }: {
      id: string;
      preserve: boolean;
      admin: boolean;
    }) => {
      if (admin) await ApiClient.media.adminRemove(id, preserve);
      else await ApiClient.media.remove(id, preserve);
      return single({ kind: 'remove', id });
    },
  );
  readonly tagging = this.commands.command(
    async ({ id, value, add }: { id: string; value: Tag; add: boolean }) => {
      if (add) await ApiClient.tag.tagMedia(id, value.id);
      else await ApiClient.tag.untagMedia(id, value.id);
      const tags = await this.revise(
        this.store.edit(id)?.tags,
        change(value, add),
        () => ApiClient.tag.getMediaTags(id).then(({ data }) => data),
      );
      if (!tags) return single();
      return single({ kind: 'patch', id, value: { tags } });
    },
  );
  readonly collecting = this.commands.command(
    async ({
      id,
      value,
      add,
    }: {
      id: string;
      value: CollectionItem;
      add: boolean;
    }) => {
      if (add) {
        const { failed } = await ApiClient.feed.add(value.id, [id]);
        if (failed.length > 0) throw new NotFoundException();
      } else {
        await ApiClient.feed.remove(value.id, [id]).catch((cause: unknown) => {
          if (!(cause instanceof NotFoundException)) throw cause;
        });
      }
      const collections = await this.revise(
        this.store.edit(id)?.collections,
        change({ id: value.id, name: value.collection.name }, add),
        () =>
          ApiClient.media.getDetails(id).then(({ collections }) => collections),
      );
      if (!collections) return single();
      return single({ kind: 'patch', id, value: { collections } });
    },
  );

  get active() {
    return this.store.active;
  }

  collection(id: string, value: CollectionItem, add: boolean) {
    return this.collecting({ id, value, add });
  }
  visibility(ids: readonly string[], visible: boolean) {
    const keys = [...ids];
    return this.commands.run(keys, async () => {
      const value = await ApiClient.media.batchVisibility(keys, visible);
      const changes: Change<ResourceItem>[] = [
        ...value.processed.map((id) => ({
          kind: 'patch' as const,
          id,
          value: { isPublic: visible },
        })),
        ...value.failed
          .filter(({ reason }) => reason === 'not_found')
          .map(({ id }) => ({ kind: 'remove' as const, id })),
      ];
      return { value, changes };
    });
  }
  deletion(ids: readonly string[], preserve: boolean) {
    const keys = [...ids];
    return this.commands.run(keys, async () => {
      const value = await ApiClient.media.batchDelete(keys, preserve);
      const changes: Change<ResourceItem>[] = value.processed.map((id) => ({
        kind: 'remove',
        id,
      }));
      return { value, changes };
    });
  }
  tags(rows: readonly Row[], edits: Changes<Tag>) {
    return this.assign(
      rows,
      edits,
      (ids, changes) => ApiClient.media.batchTags(ids, changes),
      ({ tags }) => ({ tags: assignment(tags, edits) }),
    );
  }
  collections(rows: readonly Row[], edits: Changes<Collection>) {
    return this.assign(
      rows,
      edits,
      (ids, changes) => ApiClient.media.batchCollections(ids, changes),
      ({ collections }) => ({ collections: assignment(collections, edits) }),
    );
  }
  private async revise<T extends { id: string }>(
    current: readonly T[] | undefined,
    changes: Changes<T>,
    load: () => Promise<T[] | undefined>,
  ) {
    if (current) return assignment(current, changes);
    if (!this.commands.active) return;
    return load().catch(() => undefined);
  }
  private assign(
    rows: readonly Row[],
    { added, removed }: Changes<{ id: string }>,
    send: (
      ids: string[],
      changes: { add: string[]; remove: string[] },
    ) => Promise<BatchResult>,
    project: (current: Assignment) => Assignment,
  ) {
    const keys = rows.map(({ id }) => id);
    return this.commands.run(keys, async () => {
      const value = await send(keys, {
        add: added.map(({ id }) => id),
        remove: [...removed],
      });
      const processed = new Set(value.processed);
      const changes: Change<ResourceItem>[] = rows
        .filter(({ id }) => processed.has(id))
        .map((row) => {
          const current = this.store.edit(row.id);
          return {
            kind: 'patch',
            id: row.id,
            value: project({
              tags: current?.tags ?? row.tags,
              collections: current?.collections ?? row.collections,
            }),
          };
        });
      return { value, changes };
    });
  }
  item(id: () => string) {
    const bind = action(id);
    new Query(this.store, id);
    const removal = (admin: boolean) =>
      bind(
        this.removal,
        (preserve: boolean = false) => ({ preserve, admin }),
        () => toast.error(messages.media.failedToDelete),
      );
    const selection = <T extends { id: string }>(
      has: (id: string) => boolean,
      change: (item: T, add: boolean) => Promise<boolean>,
    ) => {
      const changing = new SvelteMap<string, SvelteSet<string>>();
      return {
        has,
        state: (id: string): Status => (has(id) ? 'checked' : 'unchecked'),
        pending: (member: string) => changing.get(id())?.has(member) ?? false,
        async toggle(item: T) {
          const target = id();
          const current = changing.get(target) ?? new SvelteSet<string>();
          if (current.has(item.id)) return;
          current.add(item.id);
          changing.set(target, current);
          try {
            await change(item, !has(item.id));
          } finally {
            current.delete(item.id);
            if (current.size === 0) changing.delete(target);
          }
        },
      };
    };
    return {
      tags: selection(
        (member) =>
          this.store.edit(id())?.tags?.some((tag) => tag?.id === member) ??
          false,
        bind(
          this.tagging,
          (value: Tag, add: boolean) => ({ value, add }),
          () => toast.error(messages.tag.failedToCreate),
        ),
      ),
      collections: selection(
        (member) =>
          this.store
            .edit(id())
            ?.collections?.some((collection) => collection?.id === member) ??
          false,
        bind(
          this.collecting,
          (value: CollectionItem, add: boolean) => ({ value, add }),
          () => toast.error(messages.collection.failedToUpdate),
        ),
      ),
      setPublic: bind(
        this.publicity,
        (isPublic: boolean) => ({ isPublic }),
        () => toast.error(messages.media.failedToUpdateVisibility),
      ),
      remove: removal(false),
      description: bind(this.describing, (value: string) => ({ value })),
      alt: bind(this.captioning, (value: string) => ({ value })),
      license: bind(this.licensing, (value: License) => ({ value })),
      admin: {
        remove: removal(true),
      },
    };
  }
}
