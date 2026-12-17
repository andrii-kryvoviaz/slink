import { Category } from '@slink/lib/state/settings/category.svelte';
import { Customization } from '@slink/lib/state/settings/customization.svelte';
import { Image } from '@slink/lib/state/settings/image.svelte';
import { User } from '@slink/lib/state/settings/user.svelte';

export { Input } from '@slink/lib/state/settings/input';
export type { Model } from '@slink/lib/state/settings/category.svelte';

export class Settings {
  readonly storage = new Category('storage');
  readonly user = new User();
  readonly image = new Image();
  readonly access = new Category('access');
  readonly share = new Category('share');
  readonly customization = new Customization();
}
