<script lang="ts">
  import { page } from '$app/state';

  import { StateProvider } from '@slink/lib/state';
  import { Profile } from '@slink/lib/state/Profile.svelte';

  import type { LayoutProps } from './$types';

  let { children }: LayoutProps = $props();
</script>

{#key page.url.pathname}
  <StateProvider slices={{ Profile }}>
    {@render children()}
  </StateProvider>
{/key}
