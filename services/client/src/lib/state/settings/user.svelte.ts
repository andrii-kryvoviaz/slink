import { Category } from '@slink/lib/state/settings/category.svelte';
import type { Input } from '@slink/lib/state/settings/input';

import { toast } from '@slink/utils/ui/toast-sonner.svelte';

export class User extends Category<'user'> {
  constructor(input: Input) {
    super(input, 'user');
  }
  private optimistic = $state<{ value: string | null }>();
  get redirect() {
    if (this.optimistic) return this.optimistic.value;
    return this.saved.autoRedirectProviderId;
  }
  protected snapshot() {
    return {
      ...super.snapshot(),
      autoRedirectProviderId: this.saved.autoRedirectProviderId,
    };
  }
  async setRedirect(id: string | null) {
    if (this.pending || this.redirect === id) return;
    this.optimistic = { value: id };
    const saved = await this.write({
      ...this.saved,
      autoRedirectProviderId: id,
    });
    if (saved) this.value.autoRedirectProviderId = id;
    else if (this.active) {
      for (const message of new Set(Object.values(this.errors)))
        toast.error(message);
    }
    this.optimistic = undefined;
  }
}
