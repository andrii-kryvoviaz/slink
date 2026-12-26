<script lang="ts">
  import { Checkbox } from '@slink/ui/components/checkbox';

  import type { ImageItem } from '@slink/api/Response';

  import type { Selection } from '@slink/lib/state/core/selection.svelte';

  interface Props {
    item: ImageItem;
    selection: Selection<ImageItem>;
  }

  let { item, selection }: Props = $props();

  const checked = $derived(selection.has(item.id));

  const handleChange = () => {
    selection.toggle(item.id);
  };
</script>

<span role="presentation" onclick={(e) => e.stopPropagation()}>
  <Checkbox {checked} onCheckedChange={handleChange} />
</span>
