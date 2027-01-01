<script lang="ts">
  import * as Toolbar from '@slink/ui/components/toolbar';

  import { use } from '@slink/lib/state';

  import { Current, type Face } from '../surface';

  let { attributes, tooltip, tooltipProps, children }: Face = $props();

  const item = use(Current);
  const saving = $derived(item.pending && item.pressed !== undefined);
</script>

<Toolbar.Button
  {...attributes}
  {tooltip}
  {tooltipProps}
  active={item.done}
  loading={saving}
>
  {@render children()}
</Toolbar.Button>
