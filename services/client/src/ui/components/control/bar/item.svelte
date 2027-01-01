<script lang="ts">
  import { Plain } from '@slink/ui/components/button';

  import { use } from '@slink/lib/state';

  import { type Face, Surface } from '../surface';

  let { label, attributes, tooltip, tooltipProps, children }: Face = $props();

  const surface = use(Surface);
</script>

<Plain {...attributes} {tooltip} {tooltipProps}>
  {@render children()}
  {#if surface.labelled}
    <span class="font-medium truncate">{label}</span>
  {/if}
</Plain>
