<script lang="ts">
  import type { Tag } from '@slink/api/Resources/TagResource';
  import type { CollectionResponse } from '@slink/api/Response';

  import { account } from '@slink/lib/auth/account.svelte';
  import { features } from '@slink/lib/settings';

  import * as UploadOptions from '../Options';

  interface Props {
    disabled?: boolean;
    processing?: boolean;
    tags?: Tag[];
    collections?: CollectionResponse[];
  }

  let {
    disabled = false,
    processing = false,
    tags = $bindable([]),
    collections = $bindable([]),
  }: Props = $props();

  const showOptions = $derived(!disabled && account.signed);
</script>

{#if showOptions}
  <div class="flex flex-wrap items-center gap-2">
    {#if !features.publicOnly}
      <UploadOptions.Visibility disabled={processing} />
    {/if}
    <UploadOptions.Tags bind:value={tags} disabled={processing} />
    <UploadOptions.Collections bind:value={collections} disabled={processing} />
  </div>
{/if}
