import { ApiClient } from '@slink/api';
import { onDestroy } from 'svelte';

import { invalidate } from '$app/navigation';
import { SvelteMap } from 'svelte/reactivity';

import type { OAuthProviderDetails } from '@slink/api/Resources/OAuthResource';

import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { printErrorsAsToastMessage } from '@slink/lib/utils/ui/printErrorsAsToastMessage';

import { same } from '@slink/utils/object/same';
import { toast } from '@slink/utils/ui/toast-sonner.svelte';

export class OAuthProviderListState {
  private active = true;
  private revision = 0;
  private snapshot?: { values: OAuthProviderDetails[]; mark: number };
  private readonly entries = new SvelteMap<string, OAuthProviderDetails>();
  private order = $state<string[]>([]);
  private confirmation = $state<string | null>(null);

  private readonly deletion = mutation(
    (_signal: AbortSignal, id: string) => ApiClient.oauth.remove(id),
    {
      key: (id) => id,
      success: async (_value, id) => {
        this.revision += 1;
        this.snapshot = undefined;
        this.entries.delete(id);
        this.order = this.order.filter((value) => value !== id);
        await invalidate('app:settings');
        await invalidate('app:sso-providers');
      },
    },
  );
  private readonly update = mutation(
    (_signal: AbortSignal, id: string, enabled: boolean) =>
      ApiClient.oauth.update(id, { enabled }),
    {
      key: (id) => id,
      success: async () => {
        this.revision += 1;
        this.snapshot = undefined;
        await invalidate('app:settings');
        await invalidate('app:sso-providers');
      },
    },
  );
  private readonly move = mutation(
    (_signal: AbortSignal, id: string, position: number) =>
      ApiClient.oauth.move(id, position),
    {
      key: (id) => id,
      success: async () => {
        this.revision += 1;
        this.snapshot = undefined;
        await invalidate('app:sso-providers');
      },
    },
  );

  constructor(initial: OAuthProviderDetails[]) {
    this.apply(initial);
    onDestroy(() => {
      this.active = false;
    });
  }
  mark() {
    return this.revision;
  }
  replace(values: OAuthProviderDetails[], mark: number) {
    if (mark !== this.revision) return;
    if (this.busy) {
      this.snapshot = { values, mark };
      return;
    }
    this.apply(values);
  }
  private apply(values: OAuthProviderDetails[]) {
    const ids = values.map(({ id }) => id);
    const retained = new Set(ids);
    for (const id of this.entries.keys())
      if (!retained.has(id)) this.entries.delete(id);
    for (const value of values)
      if (!same(this.entries.get(value.id), value))
        this.entries.set(value.id, value);
    if (!same(this.order, ids)) this.order = ids;
  }
  private flush() {
    const pending = this.snapshot;
    this.snapshot = undefined;
    if (pending) this.replace(pending.values, pending.mark);
  }
  get providers() {
    return this.order
      .map((id) => this.entries.get(id))
      .filter((provider) => provider !== undefined);
  }
  private get busy() {
    return this.deletion.pending || this.update.pending || this.move.pending;
  }
  get deleteConfirmId() {
    return this.confirmation;
  }
  isDeleting(id: string) {
    return this.deletion.has(id);
  }
  requestDelete(provider: OAuthProviderDetails) {
    if (!this.busy) this.confirmation = provider.id;
  }
  cancelDelete() {
    if (!this.busy) this.confirmation = null;
  }
  private error(cause: unknown) {
    if (this.active && this.deletion.active && cause instanceof Error)
      printErrorsAsToastMessage(cause);
  }

  async confirmDelete(provider: OAuthProviderDetails) {
    if (this.busy) return;
    this.revision += 1;
    this.snapshot = undefined;
    try {
      await this.deletion(provider.id);
      if (!this.active || !this.deletion.active) return;
      this.confirmation = null;
      toast.success('Provider deleted');
    } catch (error) {
      this.error(error);
    } finally {
      this.flush();
    }
  }
  async reorder(id: string, position: number) {
    if (this.busy) return;
    const from = this.order.indexOf(id);
    if (from === -1 || from === position) return;
    this.revision += 1;
    this.snapshot = undefined;
    const previous = [...this.order];
    this.order.splice(from, 1);
    this.order.splice(position, 0, id);
    try {
      await this.move(id, position);
    } catch (error) {
      this.order = previous;
      this.error(error);
    } finally {
      this.flush();
    }
  }
  async toggle(provider: OAuthProviderDetails, enabled: boolean) {
    if (this.busy) return;
    const previous = this.entries.get(provider.id);
    if (!previous) return;
    this.revision += 1;
    this.snapshot = undefined;
    this.entries.set(provider.id, { ...previous, enabled });
    try {
      await this.update(provider.id, enabled);
    } catch (error) {
      this.entries.set(provider.id, previous);
      this.error(error);
    } finally {
      this.flush();
    }
  }
}
