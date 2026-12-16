import { ApiClient } from '@slink/api';

import { resource } from '@slink/lib/state/core/resource.svelte';

export class Storage {
  private updated = $state<Date | null>(null);
  private readonly listing = resource(
    () => undefined,
    async () => {
      const value = await ApiClient.storage.getUsage();
      this.updated = value ? new Date() : null;
      return value ?? null;
    },
  );
  get usage() {
    return this.listing.value ?? null;
  }
  get lastUpdated() {
    return this.updated;
  }
  get isEmpty() {
    return this.usage === null;
  }
  get isDisabled() {
    return this.listing.ready && this.usage === null;
  }
  get isLoading() {
    return this.listing.pending;
  }
  get hasError() {
    return this.listing.failed;
  }
  get error() {
    return this.listing.error;
  }
  get needsLoad() {
    return !this.listing.ready && !this.listing.pending;
  }
  async load() {
    if (!this.listing.pending && !this.listing.ready) await this.listing.run();
  }
  async refresh() {
    await this.listing.refresh();
  }
  public formatBytes(bytes: number): string {
    if (bytes === 0) return '0 B';

    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));

    return `${parseFloat((bytes / Math.pow(k, i)).toFixed(1))} ${sizes[i]}`;
  }
}
