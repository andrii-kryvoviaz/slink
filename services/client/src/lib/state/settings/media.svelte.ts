import { Category } from '@slink/lib/state/settings/category.svelte';
import type { Input } from '@slink/lib/state/settings/input';

export class Media extends Category<'media'> {
  constructor(input: Input) {
    super(input, 'media');
  }
  get formats() {
    return this.input.formats;
  }
  get videoFormats() {
    return this.input.videoFormats;
  }
}
