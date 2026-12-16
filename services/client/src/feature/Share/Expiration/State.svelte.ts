import { ApiClient } from '@slink/api';
import type { ShareStatusKind } from '@slink/feature/Share/share.theme';

import {
  datesEqual,
  daysUntil,
  narrowUnit,
  relativeFromDays,
  todayPlusDays,
} from '#lib/utils/date.svelte.js';
import { SvelteMap } from 'svelte/reactivity';

import { signal } from '@slink/lib/state';
import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { debounce } from '@slink/lib/utils/time/debounce';

export interface ShareExpirationConfig {
  getShareId: () => string | null;
  saved?: (id: string, value: Date | null) => void;
}

export type ShareExpirationDescription =
  | { kind: 'expired' }
  | { kind: 'today' }
  | { kind: 'in-future'; phrase: string };

export type ShareExpirationShort =
  { kind: 'expired' } | { kind: 'today' } | { kind: 'unit'; label: string };

export class ShareExpirationState {
  static readonly PRESET_DAYS = [1, 7, 30] as const;

  private _config: ShareExpirationConfig;

  private _enabled: boolean = $state(false);
  private _date: Date | null = $state(null);
  private _initial: Date | null = $state(null);
  private _hasSavedOnce: boolean = $state(false);
  private _currentShareId: string | null = null;

  private readonly lifetime = signal();
  private readonly scheduled = new SvelteMap<
    string,
    ReturnType<typeof debounce<(value: Date | null) => void>>
  >();
  private readonly faults = new SvelteMap<string, unknown>();
  private readonly _save = mutation(
    (_signal: AbortSignal, id: string, value: Date | null) =>
      ApiClient.share.setExpiration(id, value),
    {
      key: (id, _value) => id,
      success: (_result, id, value) => {
        this._config.saved?.(id, value);
        this.faults.delete(id);
        if (id !== this._config.getShareId() || !datesEqual(value, this._date))
          return;
        this._initial = value;
        this._hasSavedOnce = true;
      },
      error: (cause, id, _value) => {
        this.faults.set(id, cause);
      },
    },
  );

  constructor(config: ShareExpirationConfig) {
    this._config = config;
  }

  private _scheduleSave(value: Date | null): void {
    const id = this._config.getShareId();
    if (id === null || this.lifetime.aborted) return;
    let pending = this.scheduled.get(id);
    if (!pending) {
      const cancel = () => {
        pending?.cancel();
        this.scheduled.delete(id);
      };
      this.lifetime.addEventListener('abort', cancel, { once: true });
      pending = debounce((value: Date | null) => {
        this.lifetime.removeEventListener('abort', cancel);
        this.scheduled.delete(id);
        void this._save(id, value).catch(() => {});
      }, timing.debounce);
      this.scheduled.set(id, pending);
    }
    pending(value);
  }

  private get _days(): number | null {
    if (!this._enabled || this._date === null) {
      return null;
    }

    return daysUntil(this._date);
  }

  get enabled(): boolean {
    return this._enabled;
  }

  get date(): Date | null {
    return this._date;
  }

  set date(value: Date | null) {
    if (datesEqual(value, this._date)) {
      return;
    }

    this._date = value;

    if (!this._enabled) {
      return;
    }

    this._scheduleSave(value);
  }

  get isSaving(): boolean {
    const id = this._config.getShareId();
    return id !== null && (this.scheduled.has(id) || this._save.has(id));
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

    if (!datesEqual(this._date, this._initial)) {
      return null;
    }

    if (!this._enabled && this._date === null) {
      return null;
    }

    return 'saved';
  }

  get activePresetDays(): number | null {
    const days = this._days;

    if (days === null) {
      return null;
    }

    return ShareExpirationState.PRESET_DAYS.find((d) => d === days) ?? null;
  }

  get isExpired(): boolean {
    const days = this._days;

    return days !== null && days < 0;
  }

  get description(): ShareExpirationDescription | null {
    const days = this._days;

    if (days === null) {
      return null;
    }

    if (days < 0) {
      return { kind: 'expired' };
    }

    if (days === 0) {
      return { kind: 'today' };
    }

    return { kind: 'in-future', phrase: relativeFromDays(days) };
  }

  get descriptionShort(): ShareExpirationShort | null {
    const days = this._days;

    if (days === null) {
      return null;
    }

    if (days < 0) {
      return { kind: 'expired' };
    }

    if (days === 0) {
      return { kind: 'today' };
    }

    if (days < 7) {
      return { kind: 'unit', label: narrowUnit(days, 'day') };
    }

    if (days < 30) {
      return { kind: 'unit', label: narrowUnit(Math.floor(days / 7), 'week') };
    }

    if (days < 365) {
      return {
        kind: 'unit',
        label: narrowUnit(Math.floor(days / 30), 'month'),
      };
    }

    return { kind: 'unit', label: narrowUnit(Math.floor(days / 365), 'year') };
  }

  setFromDays(days: number): void {
    this.date = todayPlusDays(days);
  }

  toggle = (enabled: boolean): void => {
    if (enabled === this._enabled) {
      return;
    }

    this._enabled = enabled;

    if (enabled) {
      return;
    }

    if (this._date === null) {
      return;
    }

    this._date = null;
    this._scheduleSave(null);
  };

  rebindTo(shareId: string | null, expiresAt: Date | null): void {
    if (shareId === this._currentShareId) {
      return;
    }

    this._currentShareId = shareId;
    this._hasSavedOnce = false;

    if (expiresAt === null) {
      this._enabled = false;
      this._date = null;
      this._initial = null;
      return;
    }

    this._enabled = true;
    this._date = expiresAt;
    this._initial = expiresAt;
  }

  hasPending(): boolean {
    return (
      this._enabled &&
      this._date !== null &&
      !datesEqual(this._date, this._initial)
    );
  }

  async applyPending(shareId: string): Promise<void> {
    if (!this.hasPending()) {
      return;
    }

    try {
      await this._save(shareId, this._date);
    } catch (e) {
      console.error(e);
    }
  }
}

const timing = { debounce: 400 } as const;
