import { ApiClient } from '@slink/api';

import { SvelteMap, SvelteSet } from 'svelte/reactivity';

import { NotFoundException } from '@slink/api/Exceptions';
import type { CollectionResponse, ImageListingItem } from '@slink/api/Response';
import type { CollectionReference } from '@slink/api/Response/Collection/CollectionResponse';
import { type Tag, tag } from '@slink/api/Response/Tag/TagResponse';

import { resource } from '@slink/lib/state/core/resource.svelte';
import { action } from '@slink/lib/state/entity/action';
import { Query } from '@slink/lib/state/entity/query';
import { Scoped } from '@slink/lib/state/entity/scoped';
import type { Change } from '@slink/lib/state/entity/writer.svelte';
import type { Status } from '@slink/lib/state/selection';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

function image(value: ImageListingItem): ImageListingItem {
  return {
    id: value.id,
    url: value.url,
    owner: value.owner,
    attributes: value.attributes,
    metadata: value.metadata,
    license: value.license,
    bookmarkCount: value.bookmarkCount,
    isBookmarked: value.isBookmarked,
    collections: value.collections,
    tags: value.tags,
  };
}

type Details = Partial<Pick<ImageListingItem['attributes'], 'caption' | 'alt'>>;
type Assignment = Parameters<typeof ApiClient.image.batchReassign>[0];
type AssignmentPatch = Pick<ImageListingItem, 'tags' | 'collections'>;
type Membership = {
  id: string;
  tags?: readonly Tag[];
  tagIds?: readonly string[];
  collections?: readonly CollectionReference[];
  collectionIds?: readonly string[];
};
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

type Edit = { id: string; attributes: Details; admin: boolean };

async function edit({ id, attributes, admin }: Edit) {
  const { caption, ...rest } = attributes;
  const details = { ...rest, description: caption };
  if (admin) await ApiClient.image.adminUpdateDetails(id, details);
  else await ApiClient.image.updateDetails(id, details);
  return {
    value: { kind: 'single' as const },
    changes: [{ kind: 'patch' as const, id, value: { attributes } }],
  };
}

export class Images {
  readonly store = new Scoped(image);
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
            value: { attributes: { isPublic } },
          },
        ],
      };
    },
  );
  readonly licensing = this.commands.command(
    async ({
      id,
      value,
    }: {
      id: string;
      value: NonNullable<ImageListingItem['license']>;
    }) => {
      await ApiClient.image.updateDetails(id, { license: value.id });
      return {
        value: { kind: 'single' as const },
        changes: [{ kind: 'patch' as const, id, value: { license: value } }],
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
    async ({
      id,
      value,
      add,
      fallback,
    }: {
      id: string;
      value: Tag;
      add: boolean;
      fallback?: readonly Tag[];
    }) => {
      if (add) await ApiClient.tag.tagImage(id, value.id);
      else await ApiClient.tag.untagImage(id, value.id);
      let tags = membership(
        this.store.edit(id)?.tags ?? fallback,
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
      const changes: Change<ImageListingItem>[] = [];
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
      fallback,
    }: {
      id: string;
      value: CollectionResponse;
      add: boolean;
      fallback?: readonly CollectionReference[];
    }) => {
      if (add) await ApiClient.collection.addItem(value.id, id);
      else await ApiClient.collection.removeItem(value.id, id);
      let collections = membership(
        this.store.edit(id)?.collections ?? fallback,
        { id: value.id, name: value.name },
        (collection) => collection?.id === value.id,
        add,
      );
      if (collections === undefined && this.commands.active) {
        const detail = await ApiClient.image
          .getDetails(id)
          .catch(() => undefined);
        if (detail) collections = detail.collections;
      }
      const changes: Change<ImageListingItem>[] = [];
      if (collections !== undefined)
        changes.push({ kind: 'patch', id, value: { collections } });
      return { value: { kind: 'single' as const }, changes };
    },
  );

  get active() {
    return this.store.active;
  }
  pending(id: string) {
    return this.commands.pending(id);
  }

  update(id: string, attributes: Details, admin = false) {
    return this.details({ id, attributes, admin });
  }
  collection(id: string, value: CollectionResponse, add: boolean) {
    return this.collecting({ id, value, add });
  }
  visibility(ids: readonly string[], visible: boolean) {
    const keys = [...ids];
    return this.commands.run(keys, async () => {
      const value = await ApiClient.feed.expose(keys, visible);
      const changes: Change<ImageListingItem>[] = [
        ...value.processed.map((id) => ({
          kind: 'patch' as const,
          id,
          value: { attributes: { isPublic: visible } },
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
      const changes: Change<ImageListingItem>[] = value.deleted.map((id) => ({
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
        const changes: Change<ImageListingItem>[] = value.processed.flatMap(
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
  tags(id: () => string, initial?: Tag[]) {
    const query = new Query(this.store, id);
    if (initial !== undefined) query.merge(id(), { tags: initial });
    const { store } = this;
    const known = tag.array().safeParse(this.store.edit(id())?.tags);
    const seed = initial ?? (known.success ? known.data : undefined);
    const source = resource(
      id,
      async (signal, key) => {
        const read = query.read();
        try {
          const { data } = await ApiClient.tag.getImageTags(key);
          if (!signal.aborted) store.merge(key, { tags: data }, read.at);
          return { id: key, tags: data };
        } finally {
          read.close();
        }
      },
      seed === undefined ? undefined : { id: id(), tags: seed },
    );
    return {
      get value() {
        const fetched = source.value;
        const current = tag.array().safeParse(store.edit(id())?.tags);
        if (current.success) return current.data;
        if (fetched?.id === id()) return fetched.tags;
      },
      get pending() {
        return source.pending;
      },
      get error() {
        return source.error;
      },
    };
  }
  item(id: () => string, source?: () => Membership) {
    const bind = action(id);
    new Query(this.store, id);
    const read = () => this.store.snapshot(id());
    const pending = () => this.pending(id());
    const error = () => this.commands.error(id());
    const visibility = () => this.store.edit(id())?.attributes?.isPublic;
    const license = () => this.store.edit(id())?.license?.id;
    const removal = (admin: boolean) =>
      bind(
        this.removal,
        (preserve: boolean = false) => ({ preserve, admin }),
        () => toast.error(messages.image.failedToDelete),
      );
    const seed = () => {
      const current = source?.();
      if (current?.id === id()) return current;
    };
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
        (member) => {
          const items = this.store.edit(id())?.tags ?? seed()?.tags;
          return (
            items?.some((tag) => tag?.id === member) ??
            seed()?.tagIds?.includes(member) ??
            false
          );
        },
        bind(
          this.tagging,
          (value: Tag, add: boolean) => ({
            value,
            add,
            fallback: seed()?.tags,
          }),
          () => toast.error(messages.tag.failedToCreate),
        ),
      ),
      collections: selection(
        (member) => {
          const items =
            this.store.edit(id())?.collections ?? seed()?.collections;
          return (
            items?.some((collection) => collection?.id === member) ??
            seed()?.collectionIds?.includes(member) ??
            false
          );
        },
        bind(
          this.collecting,
          (value: CollectionResponse, add: boolean) => ({
            value,
            add,
            fallback: seed()?.collections,
          }),
          () => toast.error(messages.collection.failedToUpdate),
        ),
      ),
      get value() {
        return read();
      },
      get pending() {
        return pending();
      },
      get error() {
        return error();
      },
      get ready() {
        return read() !== undefined;
      },
      get isPublic() {
        return visibility();
      },
      get licenseId() {
        return license();
      },
      update: (attributes: Details) => this.update(id(), attributes),
      setPublic: bind(
        this.publicity,
        (isPublic: boolean) => ({ isPublic }),
        () => toast.error(messages.image.failedToUpdateVisibility),
      ),
      remove: removal(false),
      license: bind(
        this.licensing,
        (value: NonNullable<ImageListingItem['license']>) => ({ value }),
      ),
      admin: {
        remove: removal(true),
      },
    };
  }
}
