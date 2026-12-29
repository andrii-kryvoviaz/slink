<script lang="ts">
  import type { Snippet } from 'svelte';

  import { StateProvider } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';
  import { Storage } from '@slink/lib/state/StorageUsageStore.svelte';

  import type { LayoutData } from './$types';

  let { data, children }: { data: LayoutData; children: Snippet } = $props();
</script>

<StateProvider
  slices={{ Settings, Storage }}
  input={{
    Settings: {
      get saved() {
        return data.adminSettings;
      },
      get defaults() {
        return data.defaultSettings;
      },
      get formats() {
        return data.adminSettings.meta?.mediaFormats ?? [];
      },
      get videoFormats() {
        return data.adminSettings.meta?.videoFormats ?? [];
      },
    },
  }}
>
  {@render children()}
</StateProvider>
