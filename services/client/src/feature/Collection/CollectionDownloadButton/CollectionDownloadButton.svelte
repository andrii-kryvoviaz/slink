<script lang="ts">
  import { Button } from '@slink/ui/components/button';

  import Icon from '@iconify/svelte';

  import { routes } from '@slink/utils/url';

  interface Props {
    collectionId: string;
  }

  let { collectionId }: Props = $props();
</script>

<Button
  variant="glass"
  size="sm"
  rounded="full"
  href={routes.collection.download(collectionId)}
  download
  title="Download all as an archive"
  aria-label="Download all"
>
  {#snippet leftIcon()}
    <Icon icon="ph:download-simple" class="h-4 w-4" />
  {/snippet}
  <span class="hidden sm:inline">Download all</span>
</Button>
