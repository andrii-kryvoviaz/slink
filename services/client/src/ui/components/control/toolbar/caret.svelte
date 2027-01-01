<script lang="ts">
  import * as Toolbar from '@slink/ui/components/toolbar';

  import Icon from '@iconify/svelte';

  import type { Attributes } from '../surface';

  let { attributes }: { attributes: Attributes } = $props();
</script>

<Toolbar.Button {...attributes} class="w-[26px]">
  <Icon icon="ph:caret-down" class="h-3 w-3" />
</Toolbar.Button>
