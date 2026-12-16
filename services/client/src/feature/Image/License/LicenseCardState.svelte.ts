import { onDestroy } from 'svelte';

import { printErrorsAsToastMessage } from '#lib/utils/ui/printErrorsAsToastMessage.js';

import type { License } from '@slink/lib/enum/License';
import { use } from '@slink/lib/state';
import { Images } from '@slink/lib/state/entity';

import { getLicenseLabels } from './license.language';

export interface LicenseCardImage {
  id: string;
  license?: string | null;
}

export interface LicenseCardConfig {
  getImage: () => LicenseCardImage;
  getLicenses: () => License[];
  getLicensingEnabled: () => boolean;
  onLicenseSaved?: (license: string) => void;
}

export class LicenseCardState {
  private _config: LicenseCardConfig;
  private _prevImageId: string;

  private _selectedLicense: string = $state('');

  private readonly images = use(Images);
  private active = true;

  readonly licenses: License[] = $derived.by(() => this._config.getLicenses());

  readonly licensingEnabled: boolean = $derived.by(() =>
    this._config.getLicensingEnabled(),
  );

  readonly licenseOptions = $derived.by(() =>
    this.licenses.map((license) => ({
      value: license.id,
      label: getLicenseLabels(license.id).title,
    })),
  );

  constructor(config: LicenseCardConfig) {
    this._config = config;
    onDestroy(() => {
      this.active = false;
    });
    const image = config.getImage();
    this._prevImageId = image.id;
    this._selectedLicense = image.license ?? '';

    $effect(() => {
      const current = this._config.getImage();

      if (current.id !== this._prevImageId) {
        this._prevImageId = current.id;
        this._selectedLicense = current.license ?? '';
      }
    });

    $effect(() => {
      const current = this._config.getImage();

      if (
        this._selectedLicense &&
        this._selectedLicense !== (current.license ?? '')
      ) {
        this._save(this._selectedLicense);
      }
    });
  }

  get selectedLicense(): string {
    return this._selectedLicense;
  }

  set selectedLicense(value: string) {
    this._selectedLicense = value;
  }

  get isLoading(): boolean {
    return this.images.pending(this._config.getImage().id);
  }

  private _save = async (license: string): Promise<void> => {
    const image = this._config.getImage();
    const value = this._config
      .getLicenses()
      .find((value) => value.id === license);
    if (!value) return;
    try {
      await this.images.license(image.id, value);
    } catch (error) {
      if (this.images.active)
        printErrorsAsToastMessage(
          error instanceof Error ? error : new Error(String(error)),
        );
      return;
    }
    if (this.active && this._config.getImage().id === image.id)
      this._config.onLicenseSaved?.(license);
  };
}

export function createLicenseCardState(
  config: LicenseCardConfig,
): LicenseCardState {
  return new LicenseCardState(config);
}
