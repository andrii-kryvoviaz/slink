<script lang="ts">
  import {
    CacheSettings,
    SettingsPageLayout,
    StorageSettings,
  } from '@slink/feature/Settings';

  import { Settings } from '@slink/lib/state/SettingsPage.svelte';
  import { use } from '@slink/lib/state/use';

  import type { PageData } from './$types';

  interface Props {
    data: PageData;
  }

  let { data }: Props = $props();

  const page = use(Settings);
  let defaultSettings = $derived(data?.defaultSettings);
  let storageLoading = $derived(
    page.isLoading && page.categoryBeingSaved === 'storage',
  );
</script>

<svelte:head>
  <title>Storage Settings | Slink</title>
</svelte:head>

<SettingsPageLayout
  title="Storage"
  description="Configure storage providers and cache management"
  isInitialized={page.isInitialized}
>
  <StorageSettings
    bind:settings={page.settings.storage}
    defaultSettings={defaultSettings?.storage}
    loading={storageLoading}
    onSave={page.handleSave}
  />

  <CacheSettings />
</SettingsPageLayout>
