<script lang="ts">
  import type { Snippet } from 'svelte';

  import { StateProvider, provide } from '@slink/lib/state';
  import { Initial, Settings } from '@slink/lib/state/SettingsPage.svelte';

  import type { LayoutData } from './$types';

  let { data, children }: { data: LayoutData; children: Snippet } = $props();
  provide(Initial, data.adminSettings);
</script>

<StateProvider slices={{ Settings }}>
  {@render children()}
</StateProvider>
