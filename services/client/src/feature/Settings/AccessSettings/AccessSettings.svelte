<script lang="ts">
  import { SettingItem, SettingsPane } from '@slink/feature/Settings';
  import { Notice } from '@slink/feature/Text';
  import { Switch } from '@slink/ui/components/switch';

  import { use } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';

  const model = use(Settings).access;
</script>

<SettingsPane {model}>
  {#snippet title()}
    Access Control
  {/snippet}
  {#snippet description()}
    Configure guest access and upload permissions
  {/snippet}

  <SettingItem
    defaultValue={model.defaults?.allowGuestUploads}
    bind:value={model.value.allowGuestUploads}
  >
    {#snippet label()}
      Guest Upload
    {/snippet}
    {#snippet hint()}
      Allow unauthenticated users to upload images and videos without creating
      an account.
    {/snippet}
    <Switch
      name="accessAllowGuestUploads"
      bind:checked={model.value.allowGuestUploads}
    />

    {#snippet footer()}
      {#if model.value.allowGuestUploads}
        <Notice variant="warning" appearance="subtle" size="sm" class="px-4">
          Anyone can upload without identifying themselves. This can lead to
          uncontrolled storage growth and exposure to illegal or abusive
          content.
        </Notice>
      {/if}
    {/snippet}
  </SettingItem>

  <SettingItem
    defaultValue={model.defaults?.allowUnauthenticatedAccess}
    bind:value={model.value.allowUnauthenticatedAccess}
  >
    {#snippet label()}
      Guest Access (View-Only)
    {/snippet}
    {#snippet hint()}
      Allow unauthenticated users to browse the public gallery and open images
      and videos marked as public.
    {/snippet}
    <Switch
      name="accessAllowUnauthenticatedAccess"
      bind:checked={model.value.allowUnauthenticatedAccess}
    />
  </SettingItem>

  <SettingItem
    defaultValue={model.defaults?.requireAuthForMediaShares}
    bind:value={model.value.requireAuthForMediaShares}
  >
    {#snippet label()}
      Media Share Access
    {/snippet}
    {#snippet hint()}
      Require users to log in before opening shared media.
    {/snippet}
    <Switch
      name="accessRequireAuthForMediaShares"
      bind:checked={model.value.requireAuthForMediaShares}
    />

    {#snippet footer()}
      <Notice variant="info" appearance="subtle" size="sm" class="px-4">
        Keep this off if you intend to embed media on external sites.
      </Notice>
    {/snippet}
  </SettingItem>

  <SettingItem
    defaultValue={model.defaults?.requireAuthForCollectionShares}
    bind:value={model.value.requireAuthForCollectionShares}
  >
    {#snippet label()}
      Collection Share Access
    {/snippet}
    {#snippet hint()}
      Require users to log in before opening shared collections.
    {/snippet}
    <Switch
      name="accessRequireAuthForCollectionShares"
      bind:checked={model.value.requireAuthForCollectionShares}
    />
  </SettingItem>
</SettingsPane>
