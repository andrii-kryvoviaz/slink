import { ApiClient } from '@slink/api';
import type {
  ImageFilter,
  ImageOutputFormat,
  ImageParams,
} from '@slink/feature/Image';
import {
  Share,
  ShareExpirationState,
  SharePasswordState,
} from '@slink/feature/Share';
import { onDestroy } from 'svelte';

import { printErrorsAsToastMessage } from '#lib/utils/ui/printErrorsAsToastMessage.js';
import { PreviewUrl } from '#lib/utils/url/index.js';

import { mutation } from '@slink/lib/state/core/mutation.svelte';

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

type Applied = { expires: boolean; password: boolean };

export class ShareCardState {
  private readonly written = new Map<string, Applied>();
  private _config: ShareCardConfig;
  private active = true;
  private readonly publish = mutation(
    async (_signal, value: Publication) => {
      _signal.throwIfAborted();
      const previous = this.written.get(value.id);
      if (value.expires !== null || previous?.expires) {
        await ApiClient.share.setExpiration(value.id, value.expires);
        _signal.throwIfAborted();
        this.record(value.id, 'expires', value.expires !== null);
      }
      _signal.throwIfAborted();
      if (value.password !== null || previous?.password) {
        await ApiClient.share.setPassword(value.id, value.password);
        _signal.throwIfAborted();
        this.record(value.id, 'password', value.password !== null);
      }
      _signal.throwIfAborted();
      await ApiClient.image.publishShare(value.id);
      _signal.throwIfAborted();
      return value;
    },
    { key: (value) => value.id },
  );

  private _selectedFormat: ImageOutputFormat = $state('original');
  private _copiedKey: string | null = $state(null);
  private _copiedShareUrl: string | null = $state(null);

  private _loadTimer: ReturnType<typeof setTimeout> | null = null;
  private _activeLoad: Promise<boolean> | null = null;
  private _loadedKey: string | null = null;

  private _expirationIntent: ShareExpirationState;
  private _passwordIntent: SharePasswordState;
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
      expiresAt: this._expirationIntent.enabled
        ? (this._expirationIntent.date?.toISOString() ?? null)
        : null,
      password: this._passwordIntent.enabled
        ? this._passwordIntent.pendingPassword
        : null,
    }),
  );

  constructor(config: ShareCardConfig) {
    this._config = config;
    onDestroy(() => {
      this.active = false;
    });

    this._expirationIntent = new ShareExpirationState({
      getShareId: () => null,
    });
    this._passwordIntent = new SharePasswordState({
      getShareId: () => null,
      intent: true,
    });

    this._share = new Share({
      key: () => this._paramsKey,
      fetchShare: () => {
        const image = this._config.getImage();
        const filter = this._config.getFilter();
        const resizeParams = this._config.getResizeParams();

        return ApiClient.image.shareImage(image.id, {
          ...resizeParams,
          format: this._selectedFormat,
          filter: filter === 'none' ? undefined : filter,
        });
      },
      attributes: {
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
    let expires: Date | null = null;
    let password: string | null = null;
    if (this._expirationIntent.enabled && this._expirationIntent.date !== null)
      expires = this._expirationIntent.date;
    if (
      this._passwordIntent.enabled &&
      this._passwordIntent.pendingPassword !== null
    )
      password = this._passwordIntent.pendingPassword;
    const publication: Publication = {
      id,
      url,
      key,
      expires,
      password,
    };
    try {
      await this.publish(publication);
      if (!this.active || key !== this._compositionKey) return;
      await this._config.onPublished?.(id);
      if (!this.active || key !== this._compositionKey) return;
      this._copiedKey = key;
      this._copiedShareUrl = url;
      return url;
    } catch (error) {
      if (this.active && this.publish.active)
        printErrorsAsToastMessage(
          error instanceof Error ? error : new Error(String(error)),
        );
    }
  }

  private record(id: string, attribute: keyof Applied, enabled: boolean) {
    const previous = this.written.get(id) ?? {
      expires: false,
      password: false,
    };
    const applied = { ...previous, [attribute]: enabled };
    if (applied.expires || applied.password) this.written.set(id, applied);
    else this.written.delete(id);
    this._copiedKey = null;
    this._copiedShareUrl = null;
  }
}
