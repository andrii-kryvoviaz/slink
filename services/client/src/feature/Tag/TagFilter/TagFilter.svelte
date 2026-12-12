<script lang="ts">
  import { TagSelector } from '@slink/feature/Tag';

  import type { Tag } from '@slink/api/Resources/TagResource';

  interface Props {
    selectedTags?: Tag[];
    requireAllTags?: boolean;
    onFilterChange?: (tags: Tag[], requireAllTags: boolean) => void;
    disabled?: boolean;
    variant?: 'default' | 'neon' | 'minimal';
  }

  let {
    selectedTags = [],
    requireAllTags = false,
    onFilterChange,
    disabled = false,
    variant = 'neon',
  }: Props = $props();
</script>

<TagSelector
  {selectedTags}
  onTagsChange={(tags) => onFilterChange?.(tags, requireAllTags)}
  placeholder="Search and select tags"
  {variant}
  {disabled}
/>
