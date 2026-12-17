<script lang="ts">
  import {
    ImageSettings,
    SettingsPageLayout,
    ShareSettings,
  } from '@slink/feature/Settings';
</script>

<svelte:head>
  <title>Image Settings | Slink</title>
</svelte:head>

<SettingsPageLayout
  title="Image"
  description="Configure image handling and sharing preferences"
>
  <ImageSettings />

  <ShareSettings />
</SettingsPageLayout>
