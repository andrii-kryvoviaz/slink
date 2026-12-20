import { browser } from '$app/env';

import { resource } from '@slink/lib/state/core/resource.svelte';

import { type VersionInfo, checkForUpdates } from '@slink/utils/version';

export interface Input {
  readonly version: VersionInfo | null;
  readonly enabled: boolean;
}

export class Updates {
  private readonly listing;

  constructor(private readonly input: Input) {
    this.listing = resource(
      () => {
        if (!browser || !input.enabled) return null;
        return input.version?.version ?? null;
      },
      async (_signal, version) => {
        if (!version) return null;
        return { version, result: await checkForUpdates(version) };
      },
    );
  }

  get version() {
    return this.input.version;
  }

  get isLoading() {
    return this.listing.pending;
  }

  get result() {
    if (!browser || !this.input.enabled) return null;
    const value = this.listing.value;
    if (value?.version !== this.version?.version) return null;
    return value?.result ?? null;
  }

  get hasUpdate() {
    return this.result?.hasUpdate ?? false;
  }

  get latestRelease() {
    return this.result?.releaseInfo ?? null;
  }

  get release() {
    const release = this.latestRelease;
    if (!release) return null;
    if (this.hasUpdate) return release;
    const current = this.version?.version.replace(/^v/, '');
    if (current === release.tag_name.replace(/^v/, '')) return release;
    return null;
  }
  get clickable() {
    return this.input.enabled && this.release !== null;
  }
}
