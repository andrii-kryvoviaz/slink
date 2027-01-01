<script lang="ts">
  import { Button } from '@slink/ui/components/button';

  import type { Face } from '../surface';

  let { attributes, tooltip, tooltipProps, children }: Face = $props();
</script>

<Button
  variant="glass"
  size="icon"
  padding="none"
  rounded="md"
  {...attributes}
  {tooltip}
  {tooltipProps}
>
  {@render children()}
</Button>
