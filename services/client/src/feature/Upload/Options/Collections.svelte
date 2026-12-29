<script lang="ts">
  import { CollectionPicker } from '@slink/feature/Collection';
  import { SelectionPill } from '@slink/ui/components/pill';

  import type { CollectionItem } from '@slink/api/Response';

  interface Props {
    value?: CollectionItem[];
    disabled?: boolean;
  }

  let { value = $bindable([]), disabled = false }: Props = $props();
</script>

<CollectionPicker
  bind:value
  {disabled}
  variant="glass"
  contentProps={{
    sideOffset: 8,
    align: 'start',
    onpaste: (event: ClipboardEvent) => event.stopPropagation(),
  }}
/>

{#each value as item (item.id)}
  <SelectionPill
    label={item.collection.name}
    icon="ph:folder-simple-fill"
    variant="indigo"
    {disabled}
    onRemove={() => (value = value.filter(({ id }) => id !== item.id))}
  />
{/each}
