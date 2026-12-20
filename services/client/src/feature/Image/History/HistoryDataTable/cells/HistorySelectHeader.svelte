<script lang="ts">
  import { Checkbox } from '@slink/ui/components/checkbox';

  import type { ImageListingItem } from '@slink/api/Response';

  import type { Selection } from '@slink/lib/state/core/selection.svelte';

  interface Props {
    selection: Selection<ImageListingItem>;
    items: ImageListingItem[];
  }

  let { selection, items }: Props = $props();

  const allSelected = $derived(
    items.length > 0 && items.every((item) => selection.has(item.id)),
  );

  const someSelected = $derived(
    !allSelected && items.some((item) => selection.has(item.id)),
  );

  const handleChange = () => {
    if (allSelected) {
      selection.clear();
    } else {
      selection.all(items.map((item) => item.id));
    }
  };
</script>

<Checkbox
  checked={allSelected}
  indeterminate={someSelected}
  onCheckedChange={handleChange}
/>
