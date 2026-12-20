<script lang="ts">
  import * as Share from '@slink/feature/Share';

  import type { PageProps } from './$types';
  import Collection from './Collection.svelte';

  let { data }: PageProps = $props();
</script>

{#if !data.collectionId || data.denied}
  <Share.Unavailable />
{:else}
  {#key data.collectionId}
    <Collection {data} />
  {/key}
{/if}
