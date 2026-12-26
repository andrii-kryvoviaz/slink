import { copyImageWithFormat } from '@slink/feature/Image/ShareFormat/copyImageWithFormat';

import { downloadByLink, guard } from '#lib/utils/http/downloadByLink.js';
import { createExclusiveToggle } from '#lib/utils/state/createExclusiveToggle.svelte.js';
import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
import { routes } from '#lib/utils/url/routes/index.js';

import type { Tag } from '@slink/api/Resources/TagResource';
import type { ShareResponse } from '@slink/api/Response';
import type { CollectionReference } from '@slink/api/Response/Collection/CollectionResponse';

import { type ShareFormat, features } from '@slink/lib/settings';
import { use } from '@slink/lib/state';
import { Copy } from '@slink/lib/state/core/copy.svelte';
import { type Read, resource } from '@slink/lib/state/core/resource.svelte';
import { Images } from '@slink/lib/state/entity';
import { Shares } from '@slink/lib/state/shares.svelte';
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
  private readonly shares = use(Shares);
  private _config: ImageActionsConfig;

  private readonly images = use(Images);
  private readonly item: ReturnType<Images['item']>;
  private readonly _share: Read<ShareResponse>;

  readonly download = guard(() => this._overlays.close());
  private readonly _formatCopy = use(Copy<ShareFormat>, {
    write: (format) =>
      copyImageWithFormat(
        this._config.getImage(),
        format,
        this._resolveShareUrl,
      ),
  });
  private _overlays = createExclusiveToggle(
    'collection',
    'tag',
    'delete',
    'copyFormats',
    'overflow',
  );

  readonly visibilityIcon: string = $derived.by(() => {
    const image = this._config.getImage();
    const visible = this.item.isPublic ?? image.isPublic;
    return visible ? 'lucide:eye' : 'lucide:eye-off';
  });

  constructor(config: ImageActionsConfig) {
    this._config = config;
    this.item = this.images.item(() => config.getImage().id, config.getImage);
    this._share = resource(
      () => this._config.getImage().id,
      (_signal, id) => this.shares.issue({ imageId: id }),
    );
  }

  get hiding(): boolean {
    return this.item.setPublic.pending;
  }

  get removing(): boolean {
    return this.item.remove.pending;
  }

  get shareIsLoading(): boolean {
    return this._share.pending;
  }

  get isCopied(): boolean {
    return this._formatCopy.copied;
  }

  get overlays() {
    return this._overlays;
  }

  get collections() {
    return this.item.collections;
  }

  get tags() {
    return this.item.tags;
  }

  get visibilityAllowed(): boolean {
    const image = this._config.getImage();
    return !features.publicOnly || !(this.item.isPublic ?? image.isPublic);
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
    await this.item.setPublic(!(this.item.isPublic ?? image.isPublic));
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
    return this.shares.publish({ share: outcome.value });
  };

  handleCopy = async (format: ShareFormat): Promise<void> => {
    this._overlays.close();
    await this._formatCopy.copy(format);
  };

  handleDelete = async (
    preserveOnDiskAfterDeletion: boolean,
  ): Promise<void> => {
    if (await this.item.remove(preserveOnDiskAfterDeletion))
      this._overlays.delete = false;
  };
}
