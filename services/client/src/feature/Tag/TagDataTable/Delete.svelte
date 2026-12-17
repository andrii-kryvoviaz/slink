<script lang="ts">
  import { TagDeletePopover } from '@slink/feature/Tag';

  import type { Tag } from '@slink/api/Resources/TagResource';

  import { use } from '@slink/lib/state';
  import { submission } from '@slink/lib/state/core/submit.svelte';
  import { TagManager } from '@slink/lib/state/feed/tags.svelte';

  let {
    tag,
    onConfirm,
    onCancel,
  }: {
    tag: Tag;
    onConfirm: () => void;
    onCancel: () => void;
  } = $props();

  const manager = use(TagManager);
  const removal = submission((id: string) => manager.deleteTag(id), {
    success: () => onConfirm(),
    failure: () => {},
  });
</script>

<TagDeletePopover
  {tag}
  loading={removal.pending}
  onConfirm={() => {
    void removal(tag.id).catch(() => {});
  }}
  {onCancel}
/>
