import { ApiClient } from '@slink/api';

import { mutation } from '@slink/lib/state/core/mutation.svelte';
import { duration } from '@slink/lib/state/core/operation';
import { Category } from '@slink/lib/state/settings/category.svelte';
import type { Input } from '@slink/lib/state/settings/input';

const timing = { logo: 500 } as const;

export class Customization extends Category<'customization'> {
  readonly upload = mutation(async (file: File) => {
    const { url } = await ApiClient.setting.uploadCustomizationLogo(file);
    return url;
  }).pipe(duration({ min: timing.logo }));
  constructor(input: Input) {
    super(input, 'customization');
  }
}
