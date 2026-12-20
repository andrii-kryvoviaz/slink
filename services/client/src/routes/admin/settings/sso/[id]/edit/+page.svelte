<script lang="ts">
  import { Title } from '@slink/feature/Layout';
  import { SettingsPageLayout } from '@slink/feature/Settings';
  import { OAuthProviderForm } from '@slink/feature/Settings/OAuthSettings';
  import { BackLink } from '@slink/ui/components/back-link';

  import { goto } from '$app/navigation';

  import type { PageData } from './$types';

  interface Props {
    data: PageData;
  }

  let { data }: Props = $props();
</script>

<Title name="Edit SSO Provider" />

<SettingsPageLayout
  title="Edit Provider"
  description="Update the SSO provider configuration"
>
  {#snippet navigation()}
    <BackLink href="/admin/settings/sso" class="mb-4">Back to SSO</BackLink>
  {/snippet}
  {#key data.provider.id}
    <OAuthProviderForm
      provider={data.provider}
      globalUserSettings={data.adminSettings.user}
      onCancel={() => goto('/admin/settings/sso')}
      onSuccess={() => goto('/admin/settings/sso')}
    />
  {/key}
</SettingsPageLayout>
