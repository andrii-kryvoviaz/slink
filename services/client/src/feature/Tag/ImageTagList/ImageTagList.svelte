<script lang="ts">
  import { ApiClient } from '@slink/api';
  import { OverflowBadgeList } from '@slink/feature/Layout/OverflowBadgeList';
  import { TagBadge } from '@slink/feature/Tag';

  import { plural } from '#lib/utils/i18n/index.js';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { resource } from '@slink/lib/state/core/resource.svelte';

  import { printErrorsAsToastMessage } from '@slink/utils/ui/printErrorsAsToastMessage';

  interface Props {
    imageId: string;
    variant?: 'default' | 'neon' | 'minimal';
    showImageCount?: boolean;
    removable?: boolean;
    initialTags?: Tag[];
    onTagRemove?: (tagId: string) => void;
    disabled?: boolean;
    maxVisible?: number;
    disableHover?: boolean;
  }

  let {
    imageId,
    variant = 'default',
    showImageCount = false,
    removable = false,
    initialTags = [],
    onTagRemove,
    disabled = false,
    maxVisible,
    disableHover = false,
  }: Props = $props();

  const listing = resource(
    () => imageId,
    async (_signal, id) => {
      const response = await ApiClient.tag.getImageTags(id);
      return response.data;
    },
    initialTags.length > 0 ? initialTags : undefined,
  );

  const tags = $derived(
    initialTags.length > 0 ? initialTags : listing.value || [],
  );

  const handleRemoveTag = (tagId: string) => {
    if (disabled || !removable) return;
    onTagRemove?.(tagId);
  };

  $effect(() => {
    if (listing.error instanceof Error) {
      printErrorsAsToastMessage(listing.error);
    }
  });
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
{:else if !listing.pending}
  <p class="text-sm text-foreground-muted">No tags assigned to this image.</p>
{/if}
