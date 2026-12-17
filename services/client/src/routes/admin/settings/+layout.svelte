<script lang="ts">
  import type { Snippet } from 'svelte';

  import { StateProvider, use } from '@slink/lib/state';
  import { Input, Settings } from '@slink/lib/state/SettingsPage.svelte';

  import type { LayoutData } from './$types';

  let { data, children }: { data: LayoutData; children: Snippet } = $props();
  use.provide(Input, {
    get saved() {
      return data.adminSettings;
    },
    get defaults() {
      return data.defaultSettings;
    },
    get formats() {
      return data.adminSettings.meta?.mediaFormats ?? [];
    },
  });
</script>

<StateProvider slices={{ Settings }}>
  {@render children()}
</StateProvider>
