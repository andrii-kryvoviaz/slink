import { copyImageWithFormat } from '@slink/feature/Image/ShareFormat/copyImageWithFormat';

import { downloadByLink, guard } from '#lib/utils/http/downloadByLink.js';
import { createExclusiveToggle } from '#lib/utils/state/createExclusiveToggle.svelte.js';
import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
import { routes } from '#lib/utils/url/routes/index.js';

import type { MediaItem, ShareResponse } from '@slink/api/Response';

import { type ShareFormat, features } from '@slink/lib/settings';
import { use } from '@slink/lib/state';
import { Copy } from '@slink/lib/state/core/copy.svelte';
import { type Read, resource } from '@slink/lib/state/core/resource.svelte';
import { Images } from '@slink/lib/state/entity';
import { Shares } from '@slink/lib/state/shares.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

export interface ImageActionsConfig {
  getImage: () => MediaItem;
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
        this.shares,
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
    return this._config.getImage().isPublic ? 'lucide:eye' : 'lucide:eye-off';
  });

  constructor(config: ImageActionsConfig) {
    this._config = config;
    this.item = this.images.item(() => config.getImage().id);
    this._share = resource(
      () => this._config.getImage().id,
      (_signal, id) => this.shares.issue({ type: 'media', id }),
    );
  }

  get hiding(): boolean {
    return this.item.setPublic.pending;
  }

  get removing(): boolean {
    return this.item.remove.pending;
  }

  get type(): MediaItem['type'] {
    return this._config.getImage().type;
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
    return !features.publicOnly || !this._config.getImage().isPublic;
  }

  handleDownload = (): void => {
    if (!this.download()) return;
    const { fileName } = this._config.getImage().media;
    const directLink = routes.image.view(fileName, {
      absolute: true,
    });
    downloadByLink(directLink, fileName);
  };

  handleVisibilityChange = async (): Promise<void> => {
    await this.item.setPublic(!this._config.getImage().isPublic);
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
