<script lang="ts">
  import { customization } from '@slink/lib/settings';

  interface Props {
    name: string;
  }

  let { name }: Props = $props();
</script>

<svelte:head>
  <title>{name} | {customization.siteName}</title>
</svelte:head>
