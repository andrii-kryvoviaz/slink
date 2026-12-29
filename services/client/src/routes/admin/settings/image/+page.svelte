<script lang="ts">
  import { Title } from '@slink/feature/Layout';
  import {
    ImageSettings,
    MediaSettings,
    SettingsPageLayout,
    ShareSettings,
  } from '@slink/feature/Settings';
</script>

<Title name="Image Settings" />

<SettingsPageLayout
  title="Image"
  description="Configure image handling and sharing preferences"
>
  <MediaSettings />

  <ImageSettings />

  <ShareSettings />
</SettingsPageLayout>
