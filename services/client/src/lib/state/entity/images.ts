import { ApiClient } from '@slink/api';

import type { CollectionResponse, ImageListingItem } from '@slink/api/Response';
import type { Tag } from '@slink/api/Response/Tag/TagResponse';

import { Query } from '@slink/lib/state/entity/query';
import { Scoped } from '@slink/lib/state/entity/scoped';
import { type Change, writer } from '@slink/lib/state/entity/writer.svelte';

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

type Details = Partial<
  Pick<ImageListingItem['attributes'], 'isPublic' | 'description' | 'alt'>
>;
type Assignment = Parameters<typeof ApiClient.image.batchReassign>[0];
type Changes = Partial<Pick<ImageListingItem, 'tags' | 'collections'>>;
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

export class Images {
  readonly store = new Scoped(image);
  private readonly commands = writer(this.store);

  get active() {
    return this.commands.active;
  }
  pending(id: string) {
    return this.commands.pending(id);
  }

  update(id: string, attributes: Details, admin = false) {
    return this.commands.run([id], async () => {
      if (admin) await ApiClient.image.adminUpdateDetails(id, attributes);
      else await ApiClient.image.updateDetails(id, attributes);
      return {
        value: { kind: 'single' as const },
        changes: [{ kind: 'patch', id, value: { attributes } }],
      };
    });
  }
  license(id: string, value: NonNullable<ImageListingItem['license']>) {
    return this.commands.run([id], async () => {
      await ApiClient.image.updateDetails(id, { license: value.id });
      return {
        value: { kind: 'single' as const },
        changes: [{ kind: 'patch', id, value: { license: value } }],
      };
    });
  }
  setPublic(id: string, value: boolean, admin = false) {
    return this.update(id, { isPublic: value }, admin);
  }
  remove(id: string, options: { preserve?: boolean; admin?: boolean } = {}) {
    return this.commands.run([id], async () => {
      if (options.admin)
        await ApiClient.image.adminRemove(id, options.preserve ?? false);
      else await ApiClient.image.remove(id, options.preserve ?? false);
      return {
        value: { kind: 'single' as const },
        changes: [{ kind: 'remove', id }],
      };
    });
  }
  tag(id: string, value: Tag, add: boolean) {
    return this.commands.run([id], async () => {
      if (add) await ApiClient.tag.tagImage(id, value.id);
      else await ApiClient.tag.untagImage(id, value.id);
      const tags = membership(
        this.store.edit(id)?.tags,
        value,
        (tag) => tag?.id === value.id,
        add,
      );
      const changes: Change<ImageListingItem>[] = [];
      if (tags !== undefined)
        changes.push({ kind: 'patch', id, value: { tags } });
      return { value: { kind: 'single' as const }, changes };
    });
  }
  collection(id: string, value: CollectionResponse, add: boolean) {
    return this.commands.run([id], async () => {
      if (add) await ApiClient.collection.addItem(value.id, id);
      else await ApiClient.collection.removeItem(value.id, id);
      const collections = membership(
        this.store.edit(id)?.collections,
        { id: value.id, name: value.name },
        (collection) => collection?.id === value.id,
        add,
      );
      const changes: Change<ImageListingItem>[] = [];
      if (collections !== undefined)
        changes.push({ kind: 'patch', id, value: { collections } });
      return { value: { kind: 'single' as const }, changes };
    });
  }
  visibility(ids: readonly string[], visible: boolean) {
    const keys = [...ids];
    return this.commands.run(keys, async () => {
      const value = await ApiClient.image.batch(keys, {
        isPublic: visible,
      });
      const changes: Change<ImageListingItem>[] = value.processed.map((id) => ({
        kind: 'patch',
        id,
        value: { attributes: { isPublic: visible } },
      }));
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
  reassign(payload: Assignment, changes: ReadonlyMap<string, Changes>) {
    const patches = new Map(changes);
    return this.commands.run(Object.keys(payload), async () => {
      const value = await ApiClient.image.batchReassign(payload);
      const changes: Change<ImageListingItem>[] = value.processed.flatMap(
        (id) => {
          const value = patches.get(id);
          if (value) return [{ kind: 'patch', id, value }];
          return [];
        },
      );
      return { value, changes };
    });
  }
  item(id: () => string) {
    new Query(this.store, id);
    const read = () => this.store.snapshot(id());
    const pending = () => this.pending(id());
    const error = () => this.commands.error(id());
    const visibility = () => this.store.edit(id())?.attributes?.isPublic;
    return {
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
      update: (attributes: Details) => this.update(id(), attributes),
      setPublic: (value: boolean) => this.setPublic(id(), value),
      remove: (preserve = false) => this.remove(id(), { preserve }),
    };
  }
}
