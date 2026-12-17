import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { failure, success } from '@slink/lib/state/core/operation';
import type { Selection } from '@slink/lib/state/selection';
import { firstViolationMessage } from '@slink/lib/utils/api/firstViolationMessage';
import { toast } from '@slink/lib/utils/ui/toast-sonner.svelte';

import type { Query } from './picker.types';

export interface Input<T> {
  readonly value?: T[];
  readonly selection?: Selection<T>;
  readonly failure: string;
  open: boolean;
  query(term: () => string | null): Query<T>;
  create(name: string): Promise<T>;
  onOpen(): void;
  change(items: T[]): void;
}

export class Chooser<T extends { id: string }> {
  term = $state('');
  draft = $state<string | null>(null);
  readonly results: Query<T>;

  private readonly creation = mutation(
    ({ name }: { name: string; term: string }) => this.input.create(name),
  ).pipe(
    success((item, { term }) => {
      this.add(item);
      if (this.term === term) this.term = '';
    }),
    failure((cause) => {
      toast.error(firstViolationMessage(cause, this.input.failure));
    }),
  );

  private readonly list: Selection<T> = {
    state: (id) => {
      if (this.has(id)) return 'checked';
      return 'unchecked';
    },
    toggle: (item) => {
      const items = this.input.value ?? [];
      if (this.has(item.id)) {
        this.input.change(items.filter(({ id }) => id !== item.id));
        return;
      }
      this.input.change([...items, item]);
    },
  };

  constructor(private readonly input: Input<T>) {
    this.results = input.query(() => {
      if (this.open) return this.term;
      return null;
    });
  }

  get open(): boolean {
    return this.input.open;
  }

  set open(next: boolean) {
    this.input.open = next;
  }

  get creating(): boolean {
    return this.creation.pending;
  }

  get selection(): Selection<T> {
    return this.input.selection ?? this.list;
  }

  show = (next: boolean) => {
    if (next && !this.open) this.input.onOpen();
    if (!next && this.draft === null) this.term = '';
    this.open = next;
  };

  close = () => {
    this.term = '';
    this.open = false;
  };

  detail = (name: string) => {
    this.draft = name;
    this.open = false;
  };

  resume = () => {
    this.draft = null;
    this.term = '';
    this.open = true;
  };

  instant = (name: string) => {
    void this.creation({ name, term: this.term }).catch(() => {});
  };

  add = (item: T) => {
    this.results.add(item);
    if (this.input.selection) return;
    const items = this.input.value ?? [];
    if (items.some(({ id }) => id === item.id)) return;
    this.input.change([...items, item]);
  };

  private has(id: string): boolean {
    return this.input.value?.some((item) => item.id === id) ?? false;
  }
}
