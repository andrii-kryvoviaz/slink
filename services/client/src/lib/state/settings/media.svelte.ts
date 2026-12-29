import { Category } from '@slink/lib/state/settings/category.svelte';
import type { Input } from '@slink/lib/state/settings/input';

export class Media extends Category<'media'> {
  constructor(input: Input) {
    super(input, 'media');
  }
  get options() {
    return this.input.formats;
  }
  get fallback() {
    return this.order(this.defaults?.allowedFormats);
  }
  get formats() {
    return this.order(this.value.allowedFormats);
  }
  set formats(setting: string | undefined) {
    this.value.allowedFormats = setting;
  }
  get selected() {
    const setting = this.value.allowedFormats ?? 'all';
    if (setting === 'all') return this.options.map(({ value }) => value);
    return this.pick(setting.split(','));
  }
  set selected(values: string[]) {
    this.value.allowedFormats = this.pick(values).join(',');
  }
  private pick(names: string[]) {
    return this.options
      .map(({ value }) => value)
      .filter((value) => names.includes(value));
  }
  private order(setting?: string) {
    if (!setting || setting === 'all') return setting;
    return this.pick(setting.split(',')).join(',');
  }
}
