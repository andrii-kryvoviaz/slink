<script lang="ts">
  import {
    CacheSettings,
    SettingsPageLayout,
    StorageSettings,
  } from '@slink/feature/Settings';
</script>

<svelte:head>
  <title>Storage Settings | Slink</title>
</svelte:head>

<SettingsPageLayout
  title="Storage"
  description="Configure storage providers and cache management"
>
  <StorageSettings />

  <CacheSettings />
</SettingsPageLayout>
