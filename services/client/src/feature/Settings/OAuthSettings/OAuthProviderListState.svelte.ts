import { onDestroy } from 'svelte';

import { SvelteMap } from 'svelte/reactivity';

import type { OAuthProviderDetails } from '@slink/api/Resources/OAuthResource';

import { use } from '@slink/lib/state';
import { Providers } from '@slink/lib/state/Providers.svelte';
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
  private writing = $state(false);

  private readonly command = use(Providers);

  constructor(initial: OAuthProviderDetails[]) {
    this.apply(initial);
    onDestroy(() => {
      this.active = false;
    });
  }
  mark() {
    return this.revision + this.command.revision;
  }
  replace(values: OAuthProviderDetails[], mark: number) {
    if (mark !== this.mark()) return;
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
    return this.writing;
  }
  get deleteConfirmId() {
    return this.confirmation;
  }
  isDeleting(id: string) {
    return this.command.remove.has(id);
  }
  pending(id: string) {
    return this.writing || this.command.pending(id);
  }
  requestDelete(provider: OAuthProviderDetails) {
    if (!this.busy && !this.command.pending(provider.id))
      this.confirmation = provider.id;
  }
  cancelDelete() {
    if (!this.busy) this.confirmation = null;
  }
  private error(cause: unknown) {
    if (this.active && this.command.remove.active && cause instanceof Error)
      printErrorsAsToastMessage(cause);
  }

  private async write(run: () => Promise<void>) {
    if (this.writing || !this.active) return;
    this.writing = true;
    this.revision++;
    this.snapshot = undefined;
    try {
      await run();
    } catch (error) {
      this.error(error);
    } finally {
      this.writing = false;
      if (this.active) this.flush();
      else this.snapshot = undefined;
    }
  }
  confirmDelete(provider: OAuthProviderDetails) {
    if (this.busy || this.command.pending(provider.id)) return;
    return this.write(async () => {
      await this.command.remove(provider.id);
      if (!this.active || !this.command.remove.active) return;
      this.entries.delete(provider.id);
      this.order = this.order.filter((id) => id !== provider.id);
      this.confirmation = null;
      toast.success('Provider deleted');
    });
  }
  reorder(id: string, position: number) {
    if (this.busy || this.command.pending(id)) return;
    const from = this.order.indexOf(id);
    if (from === -1 || from === position) return;
    const previous = [...this.order];
    return this.write(async () => {
      this.order.splice(from, 1);
      this.order.splice(position, 0, id);
      try {
        await this.command.move(id, position);
      } catch (error) {
        this.order = previous;
        throw error;
      }
    });
  }
  toggle(provider: OAuthProviderDetails, enabled: boolean) {
    if (this.busy || this.command.pending(provider.id)) return;
    const previous = this.entries.get(provider.id);
    if (!previous) return;
    return this.write(async () => {
      this.entries.set(provider.id, { ...previous, enabled });
      try {
        await this.command.enable(provider.id, enabled);
      } catch (error) {
        this.entries.set(provider.id, previous);
        throw error;
      }
    });
  }
}
