import type { Snippet } from 'svelte';

import { SvelteMap } from 'svelte/reactivity';

import type { ViewMode } from '@slink/lib/settings';

export interface Registration {
  readonly is: ViewMode;
  readonly pageSize: boolean;
  readonly body: Snippet;
  readonly columns?: Snippet;
}

export class Layout {
  readonly mode: () => ViewMode;
  readonly modes = new SvelteMap<ViewMode, Registration>();
  readonly active = $derived.by(() => this.modes.get(this.mode()));
  readonly paged = $derived(Boolean(this.active?.columns));

  constructor(mode: () => ViewMode) {
    if (!mode) throw new Error('Layout requires configuration.');
    this.mode = mode;
  }

  register(registration: Registration): () => void {
    const { is } = registration;
    this.modes.set(is, registration);
    return () => {
      if (this.modes.get(is) === registration) this.modes.delete(is);
    };
  }
}
