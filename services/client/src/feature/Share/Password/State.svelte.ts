import { ApiClient } from '@slink/api';
import type { ShareStatusKind } from '@slink/feature/Share/share.theme';

import { SvelteMap } from 'svelte/reactivity';

import { mutation } from '@slink/lib/state/core/mutation.svelte';

export interface SharePasswordConfig {
  getShareId: () => string | null;
  intent?: boolean;
  saved?: (id: string, value: string | null) => void;
}

export class SharePasswordState {
  static readonly MIN_LENGTH = 6;

  private _config: SharePasswordConfig;

  private _enabled: boolean = $state(false);
  private _password: string = $state('');
  private _pending: string | null = $state(null);
  private _initialEnabled: boolean = $state(false);
  private _hasSavedOnce: boolean = $state(false);
  private _currentShareId: string | null = null;

  private readonly faults = new SvelteMap<string, unknown>();
  private readonly _save = mutation(
    (_signal: AbortSignal, id: string, value: string | null) =>
      ApiClient.share.setPassword(id, value),
    {
      key: (id, _value) => id,
      success: (_result, id, value) => {
        this._config.saved?.(id, value);
        this.faults.delete(id);
        if (id !== this._config.getShareId()) return;
        this._initialEnabled = value !== null;
        this._hasSavedOnce = true;
        if (value === this._password || value === null) this._password = '';
      },
      error: (cause, id, _value) => {
        this.faults.set(id, cause);
      },
    },
  );
  constructor(config: SharePasswordConfig) {
    this._config = config;
  }

  get enabled(): boolean {
    return this._enabled;
  }

  get isProtected(): boolean {
    return this._initialEnabled;
  }

  get password(): string {
    return this._password;
  }

  get pendingPassword(): string | null {
    return this._pending;
  }

  get hasExistingPassword(): boolean {
    return this._initialEnabled && this._password.length === 0;
  }

  get isSaving(): boolean {
    const id = this._config.getShareId();
    return id !== null && this._save.has(id);
  }

  get minLength(): number {
    return SharePasswordState.MIN_LENGTH;
  }

  get isPasswordValid(): boolean {
    return this._password.length >= SharePasswordState.MIN_LENGTH;
  }

  get status(): ShareStatusKind | null {
    if (this.isSaving) {
      return 'saving';
    }

    if (this.faults.has(this._config.getShareId() ?? '')) {
      return 'error';
    }

    if (!this._hasSavedOnce) {
      return null;
    }

    return 'saved';
  }

  setPassword = (value: string): void => {
    if (value === this._password) {
      return;
    }

    this._password = value;
  };

  commit = async (): Promise<void> => {
    if (!this._enabled) {
      return;
    }

    if (!this.isPasswordValid) {
      return;
    }

    if (this._config.intent) {
      this._pending = this._password;
      this._initialEnabled = true;
      this._password = '';
      return;
    }

    const shareId = this._config.getShareId();

    if (shareId === null) {
      return;
    }

    await this._commit(shareId, this._password);
  };

  toggle = (enabled: boolean): void => {
    if (enabled === this._enabled) {
      return;
    }

    this._enabled = enabled;

    if (enabled) {
      return;
    }

    this._password = '';

    if (!this._initialEnabled) {
      return;
    }

    if (this._config.intent) {
      this._pending = null;
      this._initialEnabled = false;
      return;
    }

    const shareId = this._config.getShareId();

    if (shareId === null) {
      return;
    }

    void this._commit(shareId, null);
  };

  private async _commit(shareId: string, password: string | null) {
    try {
      await this._save(shareId, password);
    } catch {}
  }

  rebindTo(shareId: string | null, requiresPassword: boolean): void {
    if (shareId === this._currentShareId) {
      return;
    }

    this._currentShareId = shareId;
    this._hasSavedOnce = false;
    this._password = '';
    this._enabled = requiresPassword;
    this._initialEnabled = requiresPassword;
  }
}
