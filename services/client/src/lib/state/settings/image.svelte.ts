import { Category } from '@slink/lib/state/settings/category.svelte';
import type { Input } from '@slink/lib/state/settings/input';

export class Image extends Category<'image'> {
  constructor(input: Input) {
    super(input, 'image');
  }
  get options() {
    return this.input.formats.map(({ value, label }) => ({ value, label }));
  }
  get selected() {
    const mask = this.value.allowedFormats ?? -1;
    return this.input.formats
      .filter((format) => mask & format.bit)
      .map((format) => format.value);
  }
  set selected(values: string[]) {
    this.value.allowedFormats = this.input.formats
      .filter((format) => values.includes(format.value))
      .reduce((mask, format) => mask | format.bit, 0);
  }
}
