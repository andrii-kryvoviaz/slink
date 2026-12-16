import { ApiClient } from '@slink/api';

import { BadRequestException } from '@slink/api/Exceptions/BadRequestException';

import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

export interface ShareUnlockConfig {
  shareId: string;
  onFailure?: () => void;
}

export class ShareUnlockState {
  private _config: ShareUnlockConfig;

  private _password: string = $state('');
  private _revealed: boolean = $state(false);

  private readonly _unlock = mutation(
    (_signal: AbortSignal, id: string, password: string) =>
      ApiClient.share.unlock(id, password),
    {
      success: () => {
        window.location.reload();
      },
      error: (cause, _id, _password) => {
        if (cause instanceof BadRequestException)
          toast.error(messages.share.locked.invalid);
        else toast.error(messages.share.locked.error);
        this._password = '';
        this._config.onFailure?.();
      },
    },
  );
  constructor(config: ShareUnlockConfig) {
    this._config = config;
  }

  get password(): string {
    return this._password;
  }

  set password(value: string) {
    this._password = value;
  }

  get revealed(): boolean {
    return this._revealed;
  }

  get isSubmitting(): boolean {
    return this._unlock.pending;
  }

  get isDisabled(): boolean {
    return this._password.length === 0 || this._unlock.pending;
  }

  toggleReveal = (): void => {
    this._revealed = !this._revealed;
  };

  submit = async (): Promise<void> => {
    if (this.isDisabled) {
      return;
    }

    try {
      await this._unlock(this._config.shareId, this._password);
    } catch {}
  };
}

export function createShareUnlockState(
  config: ShareUnlockConfig,
): ShareUnlockState {
  return new ShareUnlockState(config);
}
