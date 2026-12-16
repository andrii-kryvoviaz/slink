<script lang="ts">
  import {
    CustomizationSettings,
    SettingsPageLayout,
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
  let customizationLoading = $derived(
    page.isLoading && page.categoryBeingSaved === 'customization',
  );
</script>

<svelte:head>
  <title>Customization Settings | Slink</title>
</svelte:head>

<SettingsPageLayout
  title="Customization"
  description="Customize the appearance and branding of your application"
  isInitialized={page.isInitialized}
>
  <CustomizationSettings
    bind:settings={page.settings.customization}
    defaultSettings={defaultSettings?.customization}
    loading={customizationLoading}
    onSave={page.handleSave}
  />
</SettingsPageLayout>
