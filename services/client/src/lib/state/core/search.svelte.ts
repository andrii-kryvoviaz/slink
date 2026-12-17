import { watch } from 'runed';

import { SvelteMap } from 'svelte/reactivity';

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
  let waiting = $state(false);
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
  watch(key, (value) => {
    requested = value;
    if (value === null) {
      operation.reset();
      return;
    }
    const run = () => {
      waiting = false;
      void operation.execute(async (signal) => {
        const items = await load(value);
        signal.throwIfAborted();
        return { term: value, items };
      });
    };
    let timer: ReturnType<typeof setTimeout> | undefined;
    if (picker && value) {
      waiting = true;
      timer = setTimeout(run, timing.search);
    } else {
      run();
    }
    return () => {
      clearTimeout(timer);
      waiting = false;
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
        (waiting ||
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
        (waiting || operation.loading || (picker && current !== requested))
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
