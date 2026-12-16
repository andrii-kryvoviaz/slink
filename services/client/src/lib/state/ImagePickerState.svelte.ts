import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';

import type { Tag } from '@slink/api/Resources/TagResource';
import type { CollectionResponse } from '@slink/api/Response';

import { signal, use } from '@slink/lib/state';
import { PickerCatalog } from '@slink/lib/state/PickerCatalog.svelte';
import { Collections, Images, Tags } from '@slink/lib/state/entity';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

interface ImagePickerDeps<TItem extends { id: string }> {
  fetch: (searchTerm: string) => Promise<TItem[]>;
  create: (name: string) => Promise<TItem>;
  assign: (imageId: string, item: TItem) => Promise<void>;
  unassign: (imageId: string, item: TItem) => Promise<void>;
  onError: (action: 'load' | 'assign' | 'unassign') => void;
}

export class ImagePickerState<
  TItem extends { id: string },
> extends PickerCatalog<TItem> {
  private _imageId: string = $state('');
  private _assignedIds: string[] = $state([]);
  private _actionLoadingId: string | null = $state(null);
  private revision = 0;
  private readonly lifetime = signal();

  private _assign: (imageId: string, item: TItem) => Promise<void>;
  private _unassign: (imageId: string, item: TItem) => Promise<void>;
  private _onError: (action: 'load' | 'assign' | 'unassign') => void;

  constructor(deps: ImagePickerDeps<TItem>) {
    super({
      fetch: deps.fetch,
      create: deps.create,
      onLoadError: () => deps.onError('load'),
    });
    this._assign = deps.assign;
    this._unassign = deps.unassign;
    this._onError = deps.onError;
  }

  get actionLoadingId() {
    return this._actionLoadingId;
  }

  setImage(imageId: string, assignedIds: string[] = []) {
    if (this._imageId !== imageId) {
      this.revision++;
      this._actionLoadingId = null;
      this._imageId = imageId;
      this._assignedIds = [...assignedIds];
      this.invalidate();
    }
  }

  isAssigned(itemId: string): boolean {
    return this._assignedIds.includes(itemId);
  }

  isToggling(itemId: string): boolean {
    return this._actionLoadingId === itemId;
  }

  async toggle(
    item: TItem,
  ): Promise<{ added: boolean; itemId: string } | null> {
    if (this._actionLoadingId || !this._imageId) return null;

    this._actionLoadingId = item.id;
    const imageId = this._imageId;
    const revision = ++this.revision;
    const isAssigned = this.isAssigned(item.id);

    try {
      if (isAssigned) {
        await this._unassign(imageId, item);
        if (revision !== this.revision || imageId !== this._imageId)
          return null;
        this._assignedIds = this._assignedIds.filter((id) => id !== item.id);
        return { added: false, itemId: item.id };
      } else {
        await this._assign(imageId, item);
        if (revision !== this.revision || imageId !== this._imageId)
          return null;
        this._assignedIds = [...this._assignedIds, item.id];
        return { added: true, itemId: item.id };
      }
    } catch {
      if (this.lifetime.aborted) return null;
      this._onError(isAssigned ? 'unassign' : 'assign');
      return null;
    } finally {
      if (revision === this.revision) this._actionLoadingId = null;
    }
  }

  reset() {
    super.reset();
    this.revision++;
    this._imageId = '';
    this._assignedIds = [];
    this._actionLoadingId = null;
  }
}

export function createCollectionPickerState(): ImagePickerState<CollectionResponse> {
  const images = use(Images);
  const collections = use(Collections);
  return new ImagePickerState<CollectionResponse>({
    fetch: collections.search,
    create: (name) => collections.create({ name }),
    assign: async (imageId, item) => {
      await images.collection(imageId, item, true);
    },
    unassign: async (imageId, item) => {
      await images.collection(imageId, item, false);
    },
    onError: (action) =>
      toast.error(
        {
          load: messages.collection.failedToLoad,
          assign: messages.collection.failedToUpdate,
          unassign: messages.collection.failedToUpdate,
        }[action],
      ),
  });
}

export function createImageTagPickerState(): ImagePickerState<Tag> {
  const images = use(Images);
  const tags = use(Tags);
  return new ImagePickerState<Tag>({
    fetch: tags.search,
    create: (name) => tags.create({ name }),
    assign: async (imageId, item) => {
      await images.tag(imageId, item, true);
    },
    unassign: async (imageId, item) => {
      await images.tag(imageId, item, false);
    },
    onError: (action) =>
      toast.error(
        {
          load: messages.tag.failedToLoad,
          assign: messages.tag.failedToCreate,
          unassign: messages.tag.failedToCreate,
        }[action],
      ),
  });
}

export type CollectionImagePickerState = ImagePickerState<CollectionResponse>;
export type TagImagePickerState = ImagePickerState<Tag>;
