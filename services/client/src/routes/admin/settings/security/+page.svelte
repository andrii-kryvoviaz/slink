<script lang="ts">
  import { Title } from '@slink/feature/Layout';
  import {
    AccessSettings,
    SettingsPageLayout,
    UserSettings,
  } from '@slink/feature/Settings';
</script>

<Title name="Security Settings" />

<SettingsPageLayout
  title="Security"
  description="Manage access control and user authentication settings"
>
  <AccessSettings />

  <UserSettings />
</SettingsPageLayout>
