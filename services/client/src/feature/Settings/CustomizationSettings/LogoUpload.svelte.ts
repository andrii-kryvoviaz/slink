import { uploadFailedMessage } from '@slink/feature/Settings/CustomizationSettings/customizationSettings.language';

import { ValidationException } from '@slink/api/Exceptions';

import { use } from '@slink/lib/state';
import { Settings } from '@slink/lib/state/SettingsPage.svelte';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import {
  debounce,
  ignore,
  key,
  success,
} from '@slink/lib/state/core/operation';

export interface Input {
  readonly url: string;
  set(url: string): void;
}

export class LogoUpload {
  private readonly model = use(Settings).customization;
  private readonly input: Input;
  private _previewUrl = $state('');
  private _previewPending = $state(false);
  private _previewError = $state(false);

  readonly preview = mutation((url: string) => {
    this._previewError = false;
    this._previewUrl = url;
  }).pipe(
    key(() => 'preview'),
    debounce(timing.preview),
  );

  readonly pick = mutation(async (file: File) => ({
    from: this.input.url,
    url: await this.model.upload(file),
  })).pipe(
    ignore(),
    success(({ from, url }) => {
      if (from !== this.input.url) return;
      this.preview.cancel();
      this.input.set(url);
      this.show(url);
    }),
  );

  constructor(input: Input) {
    this.input = input;
    this._previewUrl = input.url;
  }

  get uploading() {
    return this.pick.pending;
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

  onPreviewLoaded(): void {
    this._previewPending = false;
    this._previewError = false;
  }

  onPreviewError(): void {
    this._previewPending = false;
    this._previewError = true;
  }

  private show(url: string) {
    if (url === this._previewUrl) return;
    this._previewPending = true;
    this._previewUrl = url;
  }

  private _resolveErrorMessage(error: unknown): string {
    if (error instanceof ValidationException) {
      return error.violations[0]?.message ?? uploadFailedMessage();
    }
    return uploadFailedMessage();
  }
}

const timing = { preview: 500 } as const;
