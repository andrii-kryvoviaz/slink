<script lang="ts">
  import { SettingsPageLayout } from '@slink/feature/Settings';
  import {
    OAuthProviderForm,
    OAuthProviderFormState,
  } from '@slink/feature/Settings/OAuthSettings';
  import { BackLink } from '@slink/ui/components/back-link';

  import { goto } from '$app/navigation';

  import { StateProvider } from '@slink/lib/state';

  import type { PageData } from './$types';

  interface Props {
    data: PageData;
  }

  let { data }: Props = $props();
</script>

<svelte:head>
  <title>Edit SSO Provider | Slink</title>
</svelte:head>

<SettingsPageLayout
  title="Edit Provider"
  description="Update the SSO provider configuration"
>
  {#snippet navigation()}
    <BackLink href="/admin/settings/sso" class="mb-4">Back to SSO</BackLink>
  {/snippet}
  {#key data.provider.id}
    <StateProvider slices={{ OAuthProviderFormState }}>
      <OAuthProviderForm
        provider={data.provider}
        globalUserSettings={data.adminSettings.user}
        onCancel={() => goto('/admin/settings/sso')}
        onSuccess={() => goto('/admin/settings/sso')}
      />
    </StateProvider>
  {/key}
</SettingsPageLayout>
