<script lang="ts">
  let { data } = $props();
</script>

<svelte:head>
  <meta property="og:type" content="website" />
  <meta property="og:url" content={data.ogMeta.url} />
  <meta property="og:title" content={data.ogMeta.title} />
  <meta property="og:description" content={data.ogMeta.description} />
  <meta property="og:image" content={data.ogMeta.imageUrl} />
  <meta property="og:image:type" content={data.ogMeta.mimeType} />
  {#if data.ogMeta.width}
    <meta property="og:image:width" content={data.ogMeta.width} />
  {/if}
  {#if data.ogMeta.height}
    <meta property="og:image:height" content={data.ogMeta.height} />
  {/if}
  <meta name="twitter:card" content="summary_large_image" />
</svelte:head>
