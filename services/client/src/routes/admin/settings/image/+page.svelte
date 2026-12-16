<script lang="ts">
  import {
    ImageSettings,
    SettingsPageLayout,
    ShareSettings,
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
  let imageLoading = $derived(
    page.isLoading && page.categoryBeingSaved === 'image',
  );
  let shareLoading = $derived(
    page.isLoading && page.categoryBeingSaved === 'share',
  );
</script>

<svelte:head>
  <title>Image Settings | Slink</title>
</svelte:head>

<SettingsPageLayout
  title="Image"
  description="Configure image handling and sharing preferences"
  isInitialized={page.isInitialized}
>
  <ImageSettings
    bind:settings={page.settings.image}
    defaultSettings={defaultSettings?.image}
    mediaFormats={data.adminSettings?.meta?.mediaFormats ?? []}
    loading={imageLoading}
    onSave={page.handleSave}
  />

  <ShareSettings
    bind:settings={page.settings.share}
    defaultSettings={defaultSettings?.share}
    loading={shareLoading}
    onSave={page.handleSave}
  />
</SettingsPageLayout>
