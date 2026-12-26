<script lang="ts">
  import { TagActionsCell } from '@slink/feature/Tag';

  import { goto } from '$app/navigation';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { tagFilterUtils } from '@slink/lib/utils/tag/tagFilterUrl';

  import { tagTreeNodeVariants } from './TagTreeView.theme';

  interface Props {
    tag: Tag;
  }

  let { tag }: Props = $props();

  const styles = tagTreeNodeVariants();

  const openInHistory = () => {
    goto(tagFilterUtils.buildHistoryUrl(tag));
  };
</script>

{#if tag.resourceCount > 0}
  <button
    type="button"
    class={styles.count()}
    title="View images"
    onclick={openInHistory}
  >
    {tag.resourceCount}
  </button>
{:else}
  <span class={styles.countEmpty()}>0</span>
{/if}
<div class={styles.actions()}>
  <TagActionsCell
    {tag}
    tone="ghost"
    triggerClass="hover:bg-transparent focus:bg-transparent dark:hover:bg-transparent dark:focus:bg-transparent"
  />
</div>
