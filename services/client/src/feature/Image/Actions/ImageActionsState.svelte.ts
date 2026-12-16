import { ApiClient } from '@slink/api';
import { ShareFormatCopyState } from '@slink/feature/Image/ShareFormat/ShareFormatCopyState.svelte';
import { copyImageWithFormat } from '@slink/feature/Image/ShareFormat/copyImageWithFormat';
import { untrack } from 'svelte';

import { downloadByLink, guard } from '#lib/utils/http/downloadByLink.js';
import { createExclusiveToggle } from '#lib/utils/state/createExclusiveToggle.svelte.js';
import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
import { routes } from '#lib/utils/url/routes/index.js';
import { page } from '$app/state';

import type { Tag } from '@slink/api/Resources/TagResource';
import type { ShareResponse } from '@slink/api/Response';
import type { CollectionReference } from '@slink/api/Response/Collection/CollectionResponse';

import type { ShareFormat } from '@slink/lib/settings';
import { use } from '@slink/lib/state';
import {
  createCollectionPickerState,
  createImageTagPickerState,
} from '@slink/lib/state/ImagePickerState.svelte';
import { type Read, resource } from '@slink/lib/state/core/resource.svelte';
import { Images } from '@slink/lib/state/entity';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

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
}

export class ImageActionsState {
  private _config: ImageActionsConfig;

  private readonly images = use(Images);
  private readonly item: ReturnType<Images['item']>;
  private readonly _share: Read<ShareResponse>;

  readonly download = guard(() => this._overlays.close());
  private _formatCopy = new ShareFormatCopyState(
    (format) =>
      copyImageWithFormat(
        this._config.getImage(),
        format,
        this._resolveShareUrl,
      ),
    timing.copy,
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
    const visible = this.item.isPublic ?? image.isPublic;
    return visible ? 'lucide:eye' : 'lucide:eye-off';
  });

  constructor(config: ImageActionsConfig) {
    this._config = config;
    this.item = this.images.item(() => config.getImage().id);
    this._share = resource(
      () => this._config.getImage().id,
      (_signal, id) => ApiClient.image.shareImage(id, {}),
    );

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
        this._share.stop();
      };
    });
  }

  get visibilityIsLoading(): boolean {
    return this.item.pending;
  }

  get shareIsLoading(): boolean {
    return this._share.pending;
  }

  get deleteIsLoading(): boolean {
    return this.item.pending;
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
    const newValue = !(this.item.isPublic ?? image.isPublic);
    try {
      await this.images.setPublic(image.id, newValue);
    } catch (error) {
      if (this.images.active)
        toast.error(messages.image.failedToUpdateVisibility);
    }
  };

  private _resolveShareUrl = async (imageId: string): Promise<string> => {
    const outcome = await this._share.run();
    if (outcome.kind === 'cancelled')
      throw new DOMException('Share cancelled', 'AbortError');
    if (outcome.kind === 'failure') {
      toast.error(messages.image.failedToGenerateShareLink);
      throw new Error('Failed to generate share link');
    }
    if (imageId !== this._config.getImage().id)
      throw new DOMException('Share cancelled', 'AbortError');
    await ApiClient.image.publishShare(outcome.value.shareId);
    return routes.share.fromResponse(outcome.value);
  };

  handleCopy = async (format: ShareFormat): Promise<void> => {
    this._overlays.close();
    await this._formatCopy.copy(format);
  };

  handleDelete = async (
    preserveOnDiskAfterDeletion: boolean,
  ): Promise<void> => {
    const image = this._config.getImage();
    try {
      await this.images.remove(image.id, {
        preserve: preserveOnDiskAfterDeletion,
      });
    } catch (error) {
      if (this.images.active) toast.error(messages.image.failedToDelete);
      return;
    }
    this._overlays.delete = false;
  };
}

export function createImageActionsState(
  config: ImageActionsConfig,
): ImageActionsState {
  return new ImageActionsState(config);
}

const timing = { copy: 1000 } as const;
