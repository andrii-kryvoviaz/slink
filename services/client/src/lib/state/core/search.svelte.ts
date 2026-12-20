import { SvelteMap } from 'svelte/reactivity';

import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { key as by, debounce } from '@slink/lib/state/core/operation';
import { watch } from '@slink/lib/state/core/watch.svelte';

import { Operation } from './resource.svelte';

const timing = { search: 300 } as const;
export type Options = { mode?: 'picker' };

export function search<T extends { id: string }>(
  term: () => string | null,
  fetch: (term: string) => Promise<T[]>,
  options: Options = {},
) {
  const picker = options.mode === 'picker';
  const operation = new Operation<{ term: string; items: T[] }>();
  const added = new SvelteMap<string, T>();
  let initial: Promise<T[]> | undefined;
  let requested = $state<string | null>(null);
  const load = (value: string) => {
    if (!picker || value !== '') return fetch(value);
    return (initial ??= fetch(value).catch((error: unknown) => {
      initial = undefined;
      throw error;
    }));
  };
  const key = () => {
    const value = term();
    return picker ? (value?.trim() ?? null) : value;
  };
  const run = (value: string) => {
    void operation.execute(async (signal) => {
      const items = await load(value);
      signal.throwIfAborted();
      return { term: value, items };
    });
  };
  const delayed = mutation(run).pipe(
    by(() => 'search'),
    debounce(timing.search),
  );
  watch(key, (value) => {
    requested = value;
    if (value === null) {
      operation.reset();
      return;
    }
    if (picker && value) {
      delayed(value).catch(() => {});
    } else {
      run(value);
    }
    return () => {
      delayed.cancel();
      operation.stop();
    };
  });
  return {
    get items() {
      const current = key();
      if (current === null) return [];
      const result = operation.data;
      if (
        picker &&
        (delayed.pending ||
          operation.loading ||
          operation.failed ||
          result?.term !== current)
      )
        return [];
      const items = result?.items ?? [];
      return [...added.values(), ...items.filter(({ id }) => !added.has(id))];
    },
    get loading() {
      const current = key();
      return (
        current !== null &&
        (delayed.pending ||
          operation.loading ||
          (picker && current !== requested))
      );
    },
    get error() {
      if (key() === requested) return operation.error;
    },
    add(item: T) {
      added.set(item.id, item);
    },
  };
}
