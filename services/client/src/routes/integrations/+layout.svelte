<script lang="ts">
  import { StateProvider } from '@slink/lib/state';
  import { Keys } from '@slink/lib/state/ApiKeyStore.svelte';

  import type { LayoutProps } from './$types';

  let { children }: LayoutProps = $props();
</script>

<StateProvider slices={{ Keys }}>
  {@render children()}
</StateProvider>
