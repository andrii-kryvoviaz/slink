<script lang="ts">
  import { Title } from '@slink/feature/Layout';
  import {
    ImageSettings,
    MediaSettings,
    SettingsPageLayout,
    ShareSettings,
  } from '@slink/feature/Settings';
</script>

<Title name="Media Settings" />

<SettingsPageLayout
  title="Media"
  description="Configure media handling and sharing preferences"
>
  <MediaSettings />

  <ImageSettings />

  <ShareSettings />
</SettingsPageLayout>
