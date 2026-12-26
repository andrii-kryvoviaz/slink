import { ApiClient } from '@slink/api';

import { SvelteMap, SvelteSet } from 'svelte/reactivity';

import { NotFoundException } from '@slink/api/Exceptions';
import type {
  CollectionItem,
  MediaItem,
  ResourceItem,
} from '@slink/api/Response';
import type { Tag } from '@slink/api/Response/Tag/TagResponse';

import type { License } from '@slink/lib/enum/License';
import { action } from '@slink/lib/state/entity/action';
import { Query } from '@slink/lib/state/entity/query';
import { Scoped } from '@slink/lib/state/entity/scoped';
import type { Change } from '@slink/lib/state/entity/writer.svelte';
import type { Status } from '@slink/lib/state/selection';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import type { DeepPartial } from '@slink/utils/object/deepMerge';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

type Details = { description?: string; alt?: string };
type Assignment = Parameters<typeof ApiClient.image.batchReassign>[0];
type AssignmentPatch = Pick<ResourceItem, 'tags' | 'collections'>;
function membership<Value>(
  previous: readonly Value[] | undefined,
  value: Value,
  matches: (member: Value) => boolean,
  add: boolean,
) {
  if (previous === undefined) return;
  const kept = previous.filter((member) => !matches(member));
  if (add) return [...kept, value];
  return kept;
}

type Edit = { id: string; attributes: Details };

function patch({ description, alt }: Details) {
  const changes: DeepPartial<MediaItem> = {};
  if (description !== undefined) changes.description = description;
  if (alt !== undefined) changes.media = { alt };
  return changes;
}

async function edit({ id, attributes }: Edit) {
  await ApiClient.image.updateDetails(id, attributes);
  return {
    value: { kind: 'single' as const },
    changes: [{ kind: 'patch' as const, id, value: patch(attributes) }],
  };
}

export class Images {
  readonly store = new Scoped<ResourceItem>();
  private readonly commands = this.store.commands;

  readonly details = this.commands.command(edit);
  readonly publicity = this.commands.command(
    async ({ id, isPublic }: { id: string; isPublic: boolean }) => {
      const { failed } = await ApiClient.feed.expose([id], isPublic);
      if (failed.length > 0) throw new NotFoundException();
      return {
        value: { kind: 'single' as const },
        changes: [
          {
            kind: 'patch' as const,
            id,
            value: { isPublic },
          },
        ],
      };
    },
  );
  readonly licensing = this.commands.command(
    async ({ id, value }: { id: string; value: License }) => {
      await ApiClient.image.updateDetails(id, { license: value.id });
      return {
        value: { kind: 'single' as const },
        changes: [
          { kind: 'patch' as const, id, value: { media: { license: value } } },
        ],
      };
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
      if (admin) await ApiClient.image.adminRemove(id, preserve);
      else await ApiClient.image.remove(id, preserve);
      return {
        value: { kind: 'single' as const },
        changes: [{ kind: 'remove' as const, id }],
      };
    },
  );
  readonly tagging = this.commands.command(
    async ({ id, value, add }: { id: string; value: Tag; add: boolean }) => {
      if (add) await ApiClient.tag.tagImage(id, value.id);
      else await ApiClient.tag.untagImage(id, value.id);
      let tags = membership(
        this.store.edit(id)?.tags,
        value,
        (tag) => tag?.id === value.id,
        add,
      );
      if (tags === undefined && this.commands.active) {
        const response = await ApiClient.tag
          .getImageTags(id)
          .catch(() => undefined);
        if (response) tags = response.data;
      }
      const changes: Change<ResourceItem>[] = [];
      if (tags !== undefined)
        changes.push({ kind: 'patch', id, value: { tags } });
      return { value: { kind: 'single' as const }, changes };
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
      let collections = membership(
        this.store.edit(id)?.collections,
        { id: value.id, name: value.collection.name },
        (collection) => collection?.id === value.id,
        add,
      );
      if (collections === undefined && this.commands.active) {
        const detail = await ApiClient.image
          .getDetails(id)
          .catch(() => undefined);
        if (detail) collections = detail.collections;
      }
      const changes: Change<ResourceItem>[] = [];
      if (collections !== undefined)
        changes.push({ kind: 'patch', id, value: { collections } });
      return { value: { kind: 'single' as const }, changes };
    },
  );

  get active() {
    return this.store.active;
  }

  update(id: string, attributes: Details) {
    return this.details({ id, attributes });
  }
  collection(id: string, value: CollectionItem, add: boolean) {
    return this.collecting({ id, value, add });
  }
  visibility(ids: readonly string[], visible: boolean) {
    const keys = [...ids];
    return this.commands.run(keys, async () => {
      const value = await ApiClient.feed.expose(keys, visible);
      const changes: Change<ResourceItem>[] = [
        ...value.processed.map((id) => ({
          kind: 'patch' as const,
          id,
          value: { isPublic: visible },
        })),
        ...value.failed.map(({ id }) => ({ kind: 'remove' as const, id })),
      ];
      return { value, changes };
    });
  }
  deletion(ids: readonly string[], preserve: boolean) {
    const keys = [...ids];
    return this.commands.run(keys, async () => {
      const value = await ApiClient.image.batchRemove(keys, preserve);
      const changes: Change<ResourceItem>[] = value.processed.map((id) => ({
        kind: 'remove',
        id,
      }));
      return { value, changes };
    });
  }
  reassign(
    rows: readonly (AssignmentPatch & { id: string })[],
    project: (base: AssignmentPatch) => AssignmentPatch,
  ) {
    return this.commands.run(
      rows.map(({ id }) => id),
      async () => {
        const patches = new Map<string, AssignmentPatch>();
        const payload: Assignment = {};
        for (const row of rows) {
          const current = this.store.edit(row.id);
          const patch = project({
            tags: current?.tags ?? row.tags,
            collections: current?.collections ?? row.collections,
          });
          const entry: Assignment[string] = {};
          if (patch.tags !== undefined)
            entry.tagIds = patch.tags.map(({ id }) => id);
          if (patch.collections !== undefined)
            entry.collectionIds = patch.collections.map(({ id }) => id);
          payload[row.id] = entry;
          patches.set(row.id, patch);
        }
        const value = await ApiClient.image.batchReassign(payload);
        const changes: Change<ResourceItem>[] = value.processed.flatMap(
          (id) => {
            const value = patches.get(id);
            if (value) return [{ kind: 'patch', id, value }];
            return [];
          },
        );
        return { value, changes };
      },
    );
  }
  item(id: () => string) {
    const bind = action(id);
    new Query(this.store, id);
    const removal = (admin: boolean) =>
      bind(
        this.removal,
        (preserve: boolean = false) => ({ preserve, admin }),
        () => toast.error(messages.image.failedToDelete),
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
        () => toast.error(messages.image.failedToUpdateVisibility),
      ),
      remove: removal(false),
      license: bind(this.licensing, (value: License) => ({ value })),
      admin: {
        remove: removal(true),
      },
    };
  }
}
