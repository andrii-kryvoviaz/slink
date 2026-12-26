import { Category } from '@slink/lib/state/settings/category.svelte';
import { Customization } from '@slink/lib/state/settings/customization.svelte';
import type { Input } from '@slink/lib/state/settings/input';
import { Media } from '@slink/lib/state/settings/media.svelte';
import { User } from '@slink/lib/state/settings/user.svelte';

export type { Input } from '@slink/lib/state/settings/input';
export type { Model } from '@slink/lib/state/settings/category.svelte';

export class Settings {
  readonly storage: Category<'storage'>;
  readonly user: User;
  readonly image: Category<'image'>;
  readonly media: Media;
  readonly access: Category<'access'>;
  readonly share: Category<'share'>;
  readonly customization: Customization;

  constructor(input: Input) {
    this.storage = new Category(input, 'storage');
    this.user = new User(input);
    this.image = new Category(input, 'image');
    this.media = new Media(input);
    this.access = new Category(input, 'access');
    this.share = new Category(input, 'share');
    this.customization = new Customization(input);
  }
}
