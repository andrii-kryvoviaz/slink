import type {
  ImageFilter,
  ImageOutputFormat,
  ImageParams,
} from '@slink/feature/Image';
import { Share } from '@slink/feature/Share';

import { printErrorsAsToastMessage } from '#lib/utils/ui/printErrorsAsToastMessage.js';
import { PreviewUrl } from '#lib/utils/url/index.js';

import { use } from '@slink/lib/state';
import { type Payload, mutation } from '@slink/lib/state/core/mutation.svelte';
import { Draft } from '@slink/lib/state/entity/field.svelte';
import { type Applied, Shares } from '@slink/lib/state/shares.svelte';

export interface ShareCardImage {
  id: string;
  fileName: string;
  supportsFormatConversion?: boolean;
  isAnimated?: boolean;
}

export interface ShareCardConfig {
  getImage: () => ShareCardImage;
  getFilter: () => ImageFilter;
  getResizeParams: () => Partial<ImageParams>;
  onPublished?: (shareId: string) => void | Promise<void>;
}

const applyFormatToFileName = (
  fileName: string,
  format: ImageOutputFormat,
): string => {
  if (format === 'original') {
    return fileName;
  }

  const lastDotIndex = fileName.lastIndexOf('.');

  if (lastDotIndex === -1) {
    return `${fileName}.${format}`;
  }

  return `${fileName.substring(0, lastDotIndex)}.${format}`;
};

type Publication = {
  id: string;
  url: string;
  key: string;
  expires: Date | null;
  password: string | null;
};

export class ShareCardState {
  private readonly shares = use(Shares);
  private readonly written = new Map<string, Applied>();
  private _config: ShareCardConfig;
  private readonly publish = mutation(
    async ({ signal, value }: Payload<{ value: Publication }>) => {
      signal.throwIfAborted();
      const applied = this.written.get(value.id) ?? {
        expires: false,
        password: false,
      };
      this.written.set(value.id, applied);
      try {
        await this.shares.customize(
          {
            shareId: value.id,
            expires: value.expires,
            password: value.password,
          },
          applied,
        );
      } finally {
        if (!applied.expires && !applied.password)
          this.written.delete(value.id);
        this._copiedKey = null;
        this._copiedShareUrl = null;
      }
      return value;
    },
    {
      key: ({ value }) => value.id,
      success: async (value) => {
        if (value.key === this._compositionKey)
          await this._config.onPublished?.(value.id);
      },
      error: (error) =>
        printErrorsAsToastMessage(
          error instanceof Error ? error : new Error(String(error)),
        ),
    },
  );

  private _selectedFormat: ImageOutputFormat = $state('original');
  private _copiedKey: string | null = $state(null);
  private _copiedShareUrl: string | null = $state(null);

  private _loadTimer: ReturnType<typeof setTimeout> | null = null;
  private _activeLoad: Promise<boolean> | null = null;
  private _loadedKey: string | null = null;

  private readonly _expirationIntent = new Draft<string | null, Date | null>(
    null,
    (date) => date?.toISOString() ?? null,
  );
  private readonly _passwordIntent = new Draft<boolean, string | null>(
    null,
    (secret) => secret !== null,
  );
  private _share: Share;

  readonly originalFormat: string = $derived.by(() => {
    const fileName = this._config.getImage().fileName;
    const lastDotIndex = fileName.lastIndexOf('.');

    if (lastDotIndex === -1) {
      return '';
    }

    return fileName.substring(lastDotIndex + 1);
  });

  readonly formattedFileName: string = $derived.by(() =>
    applyFormatToFileName(
      this._config.getImage().fileName,
      this._selectedFormat,
    ),
  );

  readonly directLink: string = $derived.by(() => {
    const { width, height, crop } = this._config.getResizeParams();
    const filter = this._config.getFilter();

    return PreviewUrl.image(
      this.formattedFileName,
      {
        width,
        height,
        crop,
        filter: filter === 'none' ? undefined : filter,
      },
      { absolute: true },
    );
  });

  private readonly _paramsKey: string = $derived.by(() =>
    JSON.stringify({
      imageId: this._config.getImage().id,
      filter: this._config.getFilter(),
      format: this._selectedFormat,
      resize: this._config.getResizeParams(),
    }),
  );

  private readonly _compositionKey: string = $derived.by(() =>
    JSON.stringify({
      params: this._paramsKey,
      expiresAt: this._expirationIntent.value,
      password: this._passwordIntent.input,
    }),
  );

  constructor(config: ShareCardConfig) {
    this._config = config;
    $effect(() => this.publish.close);

    this._share = new Share({
      key: () => this._paramsKey,
      fetchShare: () => {
        const image = this._config.getImage();
        const filter = this._config.getFilter();
        const resizeParams = this._config.getResizeParams();

        return this.shares.issue({
          imageId: image.id,
          params: {
            ...resizeParams,
            format: this._selectedFormat,
            filter: filter === 'none' ? undefined : filter,
          },
        });
      },
      fields: {
        expiration: this._expirationIntent,
        password: this._passwordIntent,
      },
    });

    $effect(() => {
      const key = this._paramsKey;

      this._loadTimer = setTimeout(() => {
        this._loadTimer = null;
        void this._loadShare(key).catch((error) =>
          printErrorsAsToastMessage(
            error instanceof Error ? error : new Error(String(error)),
          ),
        );
      }, 300);

      return () => this._clearLoadTimer();
    });
  }

  get selectedFormat(): ImageOutputFormat {
    return this._selectedFormat;
  }

  get shareUrl(): string | undefined {
    return this._share.shareUrl ?? undefined;
  }

  get isLoading(): boolean {
    return this._share.isLoading;
  }

  get share(): Share {
    return this._share;
  }

  setFormat = (format: ImageOutputFormat): void => {
    this._selectedFormat = format;
  };

  ensurePublished = async (): Promise<string | void> => {
    const isPublishedComposition =
      !this.publish.pending &&
      this._copiedKey === this._compositionKey &&
      this._share.shareUrl === this._copiedShareUrl;

    if (isPublishedComposition) {
      return this._share.shareUrl ?? undefined;
    }

    return this._publishComposition();
  };

  private _clearLoadTimer(): void {
    if (this._loadTimer === null) {
      return;
    }

    clearTimeout(this._loadTimer);
    this._loadTimer = null;
  }

  private _loadShare(key: string): Promise<boolean> {
    this._loadedKey = null;
    const pending = this._share.load().then((outcome) => {
      if (outcome.kind !== 'success' || key !== this._paramsKey) return false;
      this._loadedKey = key;
      return true;
    });
    const tracked = pending.finally(() => {
      if (this._activeLoad === tracked) this._activeLoad = null;
    });
    this._activeLoad = tracked;
    return tracked;
  }

  private async _ensureLoaded(): Promise<boolean> {
    this._clearLoadTimer();
    if (this._activeLoad) await this._activeLoad;
    if (this._loadedKey === this._paramsKey) return true;
    return this._loadShare(this._paramsKey);
  }

  private async _publishComposition(): Promise<string | void> {
    const key = this._compositionKey;
    if (!(await this._ensureLoaded()) || key !== this._compositionKey) return;
    const id = this._share.shareId;
    const url = this._share.shareUrl;
    if (id === null || url === null) return;
    const publication: Publication = {
      id,
      url,
      key,
      expires: this._expirationIntent.input,
      password: this._passwordIntent.input,
    };
    try {
      await this.publish({ value: publication });
    } catch {
      return;
    }
    if (key !== this._compositionKey) return;
    this._copiedKey = key;
    this._copiedShareUrl = url;
    return url;
  }
}
