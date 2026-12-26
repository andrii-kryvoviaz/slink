<script lang="ts">
  import { OverflowBadgeList } from '@slink/feature/Layout/OverflowBadgeList';
  import { TagBadge } from '@slink/feature/Tag';

  import { plural } from '#lib/utils/i18n/index.js';

  import type { Tag } from '@slink/api/Resources/TagResource';

  interface Props {
    tags: Tag[];
    variant?: 'default' | 'neon' | 'minimal';
    showImageCount?: boolean;
    removable?: boolean;
    onTagRemove?: (tagId: string) => void;
    disabled?: boolean;
    maxVisible?: number;
    disableHover?: boolean;
  }

  let {
    tags,
    variant = 'default',
    showImageCount = false,
    removable = false,
    onTagRemove,
    disabled = false,
    maxVisible,
    disableHover = false,
  }: Props = $props();

  const handleRemoveTag = (tagId: string) => {
    if (disabled || !removable) return;
    onTagRemove?.(tagId);
  };
</script>

{#if tags.length > 0}
  <OverflowBadgeList
    items={tags}
    {maxVisible}
    overflowLabel={(count) => plural(count, ['# more tag', '# more tags'])}
  >
    {#snippet badge(tag)}
      <TagBadge
        {tag}
        {variant}
        {disableHover}
        showFullPath={false}
        showCount={showImageCount}
        onClose={removable ? () => handleRemoveTag(tag.id) : undefined}
      />
    {/snippet}
    {#snippet overflowBadge(tag)}
      <TagBadge
        {tag}
        {variant}
        {disableHover}
        showFullPath={false}
        showCount={false}
      />
    {/snippet}
  </OverflowBadgeList>
{/if}
