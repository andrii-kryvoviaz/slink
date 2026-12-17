<script lang="ts">
  import { page } from '$app/state';

  import type { Tag } from '@slink/api/Resources/TagResource';
  import type { CollectionResponse } from '@slink/api/Response';

  import * as UploadOptions from '../Options';

  interface Props {
    disabled?: boolean;
    processing?: boolean;
    tags?: Tag[];
    collections?: CollectionResponse[];
    allowOnlyPublicImages?: boolean;
  }

  let {
    disabled = false,
    processing = false,
    tags = $bindable([]),
    collections = $bindable([]),
    allowOnlyPublicImages = false,
  }: Props = $props();

  const isUserAuthenticated = $derived(page.data.user);
  const showOptions = $derived(!disabled && isUserAuthenticated);
</script>

{#if showOptions}
  <div class="flex flex-wrap items-center gap-2">
    {#if !allowOnlyPublicImages}
      <UploadOptions.Visibility disabled={processing} />
    {/if}
    <UploadOptions.Tags bind:value={tags} disabled={processing} />
    <UploadOptions.Collections bind:value={collections} disabled={processing} />
  </div>
{/if}
