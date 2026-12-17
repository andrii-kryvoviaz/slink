<script lang="ts">
  import { Title } from '@slink/feature/Layout';
  import {
    AutoRedirectSettings,
    SettingsPageLayout,
  } from '@slink/feature/Settings';
  import {
    CallbackUrlChip,
    OAuthProviderList,
  } from '@slink/feature/Settings/OAuthSettings';
  import { Notice } from '@slink/feature/Text';
  import { BackLink } from '@slink/ui/components/back-link';
  import { SplitButton } from '@slink/ui/components/split-button';

  import { goto } from '$app/navigation';
  import Icon from '@iconify/svelte';

  import type { PageData } from './$types';

  interface Props {
    data: PageData;
  }

  let { data }: Props = $props();
</script>

<Title name="SSO Settings" />

<SettingsPageLayout
  title="Single sign-on"
  description="Identity providers your users can sign in with"
>
  {#snippet navigation()}
    <BackLink href="/admin/settings" class="mb-4">Back to Settings</BackLink>
  {/snippet}

  {#snippet meta()}
    <CallbackUrlChip class="mt-3" />
  {/snippet}

  {#snippet actions()}
    <SplitButton onclick={() => goto('/admin/settings/sso/new')}>
      Create
      {#snippet aside()}
        <Icon icon="lucide:plus" class="w-3.5 h-3.5" />
      {/snippet}
    </SplitButton>
  {/snippet}

  {#if data.failed}
    <Notice variant="error">Failed to load SSO providers.</Notice>
  {:else}
    <OAuthProviderList
      initial={data.providers}
      onEdit={(provider) => goto(`/admin/settings/sso/${provider.id}/edit`)}
    >
      {#snippet footer(listProviders)}
        <AutoRedirectSettings providers={listProviders} />
      {/snippet}
    </OAuthProviderList>
  {/if}
</SettingsPageLayout>
