import { uploadFailedMessage } from '@slink/feature/Settings/CustomizationSettings/customizationSettings.language';
import { onDestroy } from 'svelte';

import { ValidationException } from '@slink/api/Exceptions';

import { use } from '@slink/lib/state';
import { Settings } from '@slink/lib/state/SettingsPage.svelte';
import { debounce } from '@slink/lib/utils/time/debounce';

export class LogoUpload {
  private readonly model = use(Settings).customization;
  private version = 0;
  private _previewUrl = $state('');
  private _previewPending = $state(false);
  private _previewError = $state(false);

  constructor(initialPreviewUrl: string) {
    this._previewUrl = initialPreviewUrl;
    onDestroy(() => {
      this._applyPreview.cancel();
    });
  }

  get uploading() {
    return this.model.upload.pending;
  }

  get error() {
    const error = this.model.upload.error;
    if (error === undefined) return '';
    return this._resolveErrorMessage(error);
  }

  get previewUrl() {
    return this._previewUrl;
  }

  get previewError() {
    return this._previewError;
  }

  get showLoader() {
    return this.uploading || this._previewPending;
  }

  schedulePreview(url: string): void {
    this.version += 1;
    this._previewError = false;
    this._applyPreview(url);
  }

  onPreviewLoaded(): void {
    this._previewPending = false;
    this._previewError = false;
  }

  onPreviewError(): void {
    this._previewPending = false;
    this._previewError = true;
  }

  async upload(file: File): Promise<string | null> {
    const version = ++this.version;

    try {
      const url = await this.model.upload(file);
      if (version !== this.version) return null;

      if (url !== this._previewUrl) {
        this._previewPending = true;
        this._previewUrl = url;
      }

      return url;
    } catch {
      return null;
    }
  }

  private _applyPreview = debounce((url: string) => {
    this._previewUrl = url;
  }, timing.preview);

  private _resolveErrorMessage(error: unknown): string {
    if (error instanceof ValidationException) {
      return error.violations[0]?.message ?? uploadFailedMessage();
    }
    return uploadFailedMessage();
  }
}

const timing = { preview: 500 } as const;
