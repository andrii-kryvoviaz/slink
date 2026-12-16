<script lang="ts">
  import {
    AccessSettings,
    SettingsPageLayout,
    UserSettings,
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
  let accessLoading = $derived(
    page.isLoading && page.categoryBeingSaved === 'access',
  );
  let userLoading = $derived(
    page.isLoading && page.categoryBeingSaved === 'user',
  );
</script>

<svelte:head>
  <title>Security Settings | Slink</title>
</svelte:head>

<SettingsPageLayout
  title="Security"
  description="Manage access control and user authentication settings"
  isInitialized={page.isInitialized}
>
  <AccessSettings
    bind:settings={page.settings.access}
    defaultSettings={defaultSettings?.access}
    loading={accessLoading}
    onSave={page.handleSave}
  />

  <UserSettings
    bind:settings={page.settings.user}
    defaultSettings={defaultSettings?.user}
    loading={userLoading}
    onSave={page.handleSave}
  />
</SettingsPageLayout>
