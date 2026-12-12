import { ApiClient } from '@slink/api';
import { untrack } from 'svelte';

import { downloadByLink, guard } from '#lib/utils/http/downloadByLink.js';
import { createExclusiveToggle } from '#lib/utils/state/createExclusiveToggle.svelte.js';
import { bindRequestState } from '#lib/utils/store/bindRequestState.svelte.js';
import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
import { routes } from '#lib/utils/url/routes/index.js';
import { page } from '$app/state';

import { ReactiveState } from '@slink/api/ReactiveState';
import type { Tag } from '@slink/api/Resources/TagResource';
import type { ImageListingItem, ShareResponse } from '@slink/api/Response';
import type { CollectionReference } from '@slink/api/Response/Collection/CollectionResponse';

import type { ShareFormat } from '@slink/lib/settings';
import {
  createCollectionPickerState,
  createImageTagPickerState,
} from '@slink/lib/state/ImagePickerState.svelte';
import type { Store } from '@slink/lib/state/entity';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { ShareFormatCopyState } from '../ShareFormat/ShareFormatCopyState.svelte';
import { copyImageWithFormat } from '../ShareFormat/copyImageWithFormat';

export interface ImageActionsConfig {
  getImage: () => {
    id: string;
    fileName: string;
    isPublic: boolean;
    collectionIds?: string[];
    collections?: CollectionReference[];
    tagIds?: string[];
    tags?: Tag[];
  };
  onImageUpdate: (image: {
    id: string;
    fileName: string;
    isPublic: boolean;
    collectionIds?: string[];
    tagIds?: string[];
  }) => void;
  images: Store<ImageListingItem>;
}

export class ImageActionsState {
  private _config: ImageActionsConfig;

  private _visibility = bindRequestState(
    ReactiveState(
      (imageId: string, isPublic: boolean) =>
        ApiClient.image.updateDetails(imageId, { isPublic }),
      { minExecutionTime: 300 },
    ),
  );

  private _deletion = bindRequestState(
    ReactiveState((imageId: string, preserveOnDisk: boolean) =>
      ApiClient.image.remove(imageId, preserveOnDisk),
    ),
  );

  private _share = bindRequestState<ShareResponse>(
    ReactiveState<ShareResponse>(
      (imageId: string) => ApiClient.image.shareImage(imageId, {}),
      { minExecutionTime: 300 },
    ),
  );

  readonly download = guard(() => this._overlays.close());
  private _formatCopy = new ShareFormatCopyState(
    (format) =>
      copyImageWithFormat(
        this._config.getImage(),
        format,
        this._resolveShareUrl,
      ),
    1000,
  );
  private _overlays = createExclusiveToggle(
    'collection',
    'tag',
    'delete',
    'copyFormats',
    'overflow',
  );

  private _collectionPickerState = createCollectionPickerState();

  private _tagPickerState = createImageTagPickerState();

  private _allowOnlyPublicImages = $derived(
    page.data.globalSettings?.image?.allowOnlyPublicImages || false,
  );

  readonly visibilityIcon: string = $derived.by(() => {
    const image = this._config.getImage();
    return image.isPublic ? 'lucide:eye' : 'lucide:eye-off';
  });

  constructor(config: ImageActionsConfig) {
    this._config = config;

    $effect(() => {
      const image = this._config.getImage();
      this._collectionPickerState.setImage(image.id, image.collectionIds ?? []);
      this._tagPickerState.setImage(image.id, image.tagIds ?? []);
    });

    $effect(() => {
      if (this._overlays.collection) {
        untrack(() => this._collectionPickerState.load());
      }
    });

    $effect(() => {
      if (this._overlays.tag) {
        untrack(() => this._tagPickerState.load());
      }
    });

    $effect(() => {
      return () => {
        this._visibility.dispose();
        this._deletion.dispose();
        this._share.dispose();
      };
    });
  }

  get visibilityIsLoading(): boolean {
    return this._visibility.isLoading;
  }

  get shareIsLoading(): boolean {
    return this._share.isLoading;
  }

  get deleteIsLoading(): boolean {
    return this._deletion.isLoading;
  }

  get isCopied(): boolean {
    return this._formatCopy.copied;
  }

  get overlays() {
    return this._overlays;
  }

  get collectionPickerState() {
    return this._collectionPickerState;
  }

  get tagPickerState() {
    return this._tagPickerState;
  }

  readonly creating = $state({ collection: false, tag: false });

  create(kind: 'collection' | 'tag') {
    this.overlays.suspend();
    this.creating[kind] = true;
  }

  get visibilityAllowed(): boolean {
    return !this._allowOnlyPublicImages;
  }

  handleDownload = (): void => {
    if (!this.download()) return;
    const image = this._config.getImage();
    const directLink = routes.image.view(image.fileName, {
      absolute: true,
    });
    downloadByLink(directLink, image.fileName);
  };

  handleVisibilityChange = async (): Promise<void> => {
    const image = this._config.getImage();
    const newValue = !image.isPublic;
    await this._visibility.run(image.id, newValue);
    if (this._visibility.error) {
      toast.error(messages.image.failedToUpdateVisibility);
      return;
    }
    const updated = { ...image, isPublic: newValue };
    this._config.onImageUpdate(updated);
    this._config.images.patch(image.id, {
      attributes: { isPublic: newValue },
    });
  };

  private _resolveShareUrl = async (imageId: string): Promise<string> => {
    await this._share.run(imageId);
    if (this._share.error || !this._share.data) {
      toast.error(messages.image.failedToGenerateShareLink);
      throw new Error('Failed to generate share link');
    }
    await ApiClient.image.publishShare(this._share.data.shareId);
    return routes.share.fromResponse(this._share.data);
  };

  handleCopy = async (format: ShareFormat): Promise<void> => {
    this._overlays.close();
    await this._formatCopy.copy(format);
  };

  private _mergeItems<TItem extends { id: string }>(
    ids: string[],
    existing: TItem[],
    resolved: TItem[],
  ): TItem[] {
    const known = new Map(
      [...existing, ...resolved].map((item) => [item.id, item]),
    );
    return ids
      .map((id) => known.get(id))
      .filter((item): item is TItem => item !== undefined);
  }

  handleCollectionToggle = ({
    added,
    itemId,
  }: {
    added: boolean;
    itemId: string;
  }): void => {
    const image = this._config.getImage();
    const ids = image.collectionIds ?? [];
    const newIds = added ? [...ids, itemId] : ids.filter((id) => id !== itemId);
    this._config.onImageUpdate({ ...image, collectionIds: newIds });
    const references = this._mergeItems(
      newIds,
      image.collections ?? [],
      this._collectionPickerState
        .resolve(newIds)
        .map(({ id, name }) => ({ id, name })),
    );
    this._config.images.patch(image.id, { collections: references });
  };

  handleTagToggle = ({
    added,
    itemId,
  }: {
    added: boolean;
    itemId: string;
  }): void => {
    const image = this._config.getImage();
    const ids = image.tagIds ?? [];
    const newIds = added ? [...ids, itemId] : ids.filter((id) => id !== itemId);
    this._config.onImageUpdate({ ...image, tagIds: newIds });
    const tags = this._mergeItems(
      newIds,
      image.tags ?? [],
      this._tagPickerState.resolve(newIds),
    );
    this._config.images.patch(image.id, { tags });
  };

  handleDelete = async (
    preserveOnDiskAfterDeletion: boolean,
  ): Promise<void> => {
    const image = this._config.getImage();
    await this._deletion.run(image.id, preserveOnDiskAfterDeletion);
    if (this._deletion.error) {
      toast.error(messages.image.failedToDelete);
      return;
    }
    this._overlays.delete = false;
    this._config.images.remove([image.id]);
  };
}

export function createImageActionsState(
  config: ImageActionsConfig,
): ImageActionsState {
  return new ImageActionsState(config);
}
