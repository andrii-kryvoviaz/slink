<script lang="ts">
  import {
    AccessSettings,
    SettingsPageLayout,
    UserSettings,
  } from '@slink/feature/Settings';
</script>

<svelte:head>
  <title>Security Settings | Slink</title>
</svelte:head>

<SettingsPageLayout
  title="Security"
  description="Manage access control and user authentication settings"
>
  <AccessSettings />

  <UserSettings />
</SettingsPageLayout>
