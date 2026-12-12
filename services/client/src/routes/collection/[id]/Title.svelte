<script lang="ts">
  let { name }: { name?: string } = $props();
</script>

<svelte:head>
  <title>{name ?? 'Collection'} | Slink</title>
</svelte:head>
