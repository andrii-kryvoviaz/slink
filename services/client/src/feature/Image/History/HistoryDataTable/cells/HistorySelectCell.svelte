<script lang="ts">
  import { Checkbox } from '@slink/ui/components/checkbox';

  import type { MediaItem } from '@slink/api/Response';

  import type { Selection } from '@slink/lib/state/core/selection.svelte';

  interface Props {
    item: MediaItem;
    selection: Selection<MediaItem>;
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
