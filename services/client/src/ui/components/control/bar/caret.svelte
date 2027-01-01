<script lang="ts">
  import { ButtonGroupItem } from '@slink/ui/components/button-group';

  import Icon from '@iconify/svelte';

  import type { Attributes } from '../surface';
  import { caret } from './theme';

  let { attributes }: { attributes: Attributes } = $props();
</script>

<ButtonGroupItem {...attributes} variant="secondary" class={caret}>
  <Icon icon="ph:caret-down" class="h-2.5 w-2.5" />
</ButtonGroupItem>
