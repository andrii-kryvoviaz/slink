import type { Format } from '@slink/lib/settings/Type/MediaFormat';
import { of, rank } from '@slink/lib/settings/formats';

const PREFERRED_ORDER = ['jpeg', 'png', 'gif', 'webp'];
const VISIBLE_COUNT = 6;

class SupportedFormats {
  #source: () => string[] = $state(() => []);
  #known: () => Format[] = $state(() => []);
  #expanded = $state(false);

  #order = $derived([
    ...PREFERRED_ORDER,
    ...of(this.#known(), 'video').map(({ value }) => value),
  ]);
  #ordered = $derived(
    [...this.#source()].sort(
      (a, b) => rank(this.#order, a) - rank(this.#order, b),
    ),
  );
  #hiddenCount = $derived(Math.max(0, this.#ordered.length - VISIBLE_COUNT));
  #visible = $derived.by(() => {
    if (this.#expanded || this.#hiddenCount === 0) return this.#ordered;
    return this.#ordered.slice(0, VISIBLE_COUNT);
  });

  constructor(source: () => string[], known: () => Format[]) {
    this.#source = source;
    this.#known = known;
  }

  get all() {
    return this.#ordered;
  }

  get visible() {
    return this.#visible;
  }

  get hiddenCount() {
    return this.#hiddenCount;
  }

  get expanded() {
    return this.#expanded;
  }

  toggle(): void {
    this.#expanded = !this.#expanded;
  }
}

export function useSupportedFormats(
  formats: () => string[],
  known: () => Format[],
) {
  return new SupportedFormats(formats, known);
}
