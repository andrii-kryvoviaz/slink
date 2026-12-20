<script lang="ts">
  import { TagPicker } from '@slink/feature/Tag';
  import { SelectionPill } from '@slink/ui/components/pill';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { getTagLastSegment } from '@slink/lib/utils/tag';

  interface Props {
    value?: Tag[];
    disabled?: boolean;
  }

  let { value = $bindable([]), disabled = false }: Props = $props();
</script>

<TagPicker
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
    label={getTagLastSegment(item)}
    icon="ph:tag-fill"
    variant="blue"
    {disabled}
    onRemove={() => (value = value.filter(({ id }) => id !== item.id))}
  />
{/each}
