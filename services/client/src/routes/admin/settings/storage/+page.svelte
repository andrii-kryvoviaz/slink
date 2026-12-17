<script lang="ts">
  import { Title } from '@slink/feature/Layout';
  import {
    CacheSettings,
    SettingsPageLayout,
    StorageSettings,
  } from '@slink/feature/Settings';
</script>

<Title name="Storage Settings" />

<SettingsPageLayout
  title="Storage"
  description="Configure storage providers and cache management"
>
  <StorageSettings />

  <CacheSettings />
</SettingsPageLayout>
