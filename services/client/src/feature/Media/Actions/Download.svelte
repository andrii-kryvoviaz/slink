<script lang="ts">
  import * as Control from '@slink/ui/components/control';

  import { routes } from '#lib/utils/url/routes/index.js';

  import { use } from '@slink/lib/state';

  import { State } from './State.svelte';

  let { href }: { href?: string } = $props();

  const actions = use(State);

  const file = $derived(actions.item.media.fileName);
</script>

<Control.Item
  label="Download"
  action={actions.download}
  tone="primary"
  href={href ?? routes.media.view(file)}
  download={file}
>
  <Control.Icon name="lucide:download" />
</Control.Item>
