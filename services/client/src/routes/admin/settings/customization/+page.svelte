<script lang="ts">
  import {
    CustomizationSettings,
    SettingsPageLayout,
  } from '@slink/feature/Settings';
</script>

<svelte:head>
  <title>Customization Settings | Slink</title>
</svelte:head>

<SettingsPageLayout
  title="Customization"
  description="Customize the appearance and branding of your application"
>
  <CustomizationSettings />
</SettingsPageLayout>
