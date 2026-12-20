import { Category } from '@slink/lib/state/settings/category.svelte';
import { Customization } from '@slink/lib/state/settings/customization.svelte';
import { Image } from '@slink/lib/state/settings/image.svelte';
import type { Input } from '@slink/lib/state/settings/input';
import { User } from '@slink/lib/state/settings/user.svelte';

export type { Input } from '@slink/lib/state/settings/input';
export type { Model } from '@slink/lib/state/settings/category.svelte';

export class Settings {
  readonly storage: Category<'storage'>;
  readonly user: User;
  readonly image: Image;
  readonly access: Category<'access'>;
  readonly share: Category<'share'>;
  readonly customization: Customization;

  constructor(input: Input) {
    this.storage = new Category(input, 'storage');
    this.user = new User(input);
    this.image = new Image(input);
    this.access = new Category(input, 'access');
    this.share = new Category(input, 'share');
    this.customization = new Customization(input);
  }
}
