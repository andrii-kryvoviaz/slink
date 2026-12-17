import { ApiClient } from '@slink/api';

import { adapt, mutation } from '@slink/lib/state/core/mutation.svelte';
import { Category } from '@slink/lib/state/settings/category.svelte';

import { withMinDuration } from '@slink/utils/time/withMinDuration';

const timing = { logo: 500 } as const;

export class Customization extends Category<'customization'> {
  readonly upload = adapt(
    mutation(async ({ file }: { file: File }) => {
      const { url } = await withMinDuration(
        ApiClient.setting.uploadCustomizationLogo(file),
        timing.logo,
      );
      return url;
    }),
    (file: File) => ({ file }),
  );
  constructor() {
    super('customization');
  }
}
