<script lang="ts">
  import { SettingsPageLayout } from '@slink/feature/Settings';
  import {
    OAuthProviderForm,
    OAuthProviderFormState,
    OAuthProviderSelect,
  } from '@slink/feature/Settings/OAuthSettings';
  import { BackLink } from '@slink/ui/components/back-link';

  import { goto } from '$app/navigation';

  import { OAuthProviderConfig } from '@slink/lib/auth/oauth';
  import { StateProvider } from '@slink/lib/state';

  import type { PageData } from './$types';

  interface Props {
    data: PageData;
  }

  let { data }: Props = $props();

  let preset = $state<string | null>(null);
  const description = $derived(
    preset === null
      ? 'Select an identity provider to configure'
      : `Configure the ${OAuthProviderConfig.resolve(preset).name} provider`,
  );
</script>

<svelte:head>
  <title>Add SSO Provider | Slink</title>
</svelte:head>

<SettingsPageLayout title="Add Provider" {description}>
  {#snippet navigation()}
    <BackLink href="/admin/settings/sso" class="mb-4">Back to SSO</BackLink>
  {/snippet}
  {#if preset === null}
    <OAuthProviderSelect onSelect={(slug) => (preset = slug)} />
  {:else}
    {#key preset}
      <StateProvider slices={{ OAuthProviderFormState }}>
        <OAuthProviderForm
          {preset}
          globalUserSettings={data.adminSettings.user}
          onChangeProvider={() => (preset = null)}
          onCancel={() => goto('/admin/settings/sso')}
          onSuccess={() => goto('/admin/settings/sso')}
        />
      </StateProvider>
    {/key}
  {/if}
</SettingsPageLayout>
