<script lang="ts">
  import { SettingItem, SettingsPane } from '@slink/feature/Settings';
  import { Notice } from '@slink/feature/Text';
  import { FileSizeInput } from '@slink/ui/components/input';
  import { Switch } from '@slink/ui/components/switch';

  import { use } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';

  import Formats from './Formats.svelte';

  const model = use(Settings).media;
</script>

<SettingsPane {model}>
  {#snippet title()}
    Media Settings
  {/snippet}
  {#snippet description()}
    Configure upload limits, allowed formats and licensing for media
  {/snippet}

  {#snippet children(errors)}
    <SettingItem
      defaultValue={model.defaults?.maxSize}
      bind:value={model.value.maxSize}
    >
      {#snippet label()}
        Maximum File Size
      {/snippet}
      {#snippet hint()}
        Set the maximum size limit for image and video uploads
      {/snippet}
      <FileSizeInput
        name="mediaMaxSize"
        bind:value={model.value.maxSize}
        error={errors['media.maxSize']}
      />
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.chunkSize}
      bind:value={model.value.chunkSize}
    >
      {#snippet label()}
        Upload Chunk Size
      {/snippet}
      {#snippet hint()}
        Size of each upload chunk. Smaller chunks improve resumability on slow
        connections
      {/snippet}
      <FileSizeInput
        name="mediaChunkSize"
        bind:value={model.value.chunkSize}
        error={errors['media.chunkSize']}
      />
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.allowOnlyPublicMedia}
      bind:value={model.value.allowOnlyPublicMedia}
    >
      {#snippet label()}
        Allow Only Public Images
      {/snippet}
      <Switch
        name="mediaAllowOnlyPublicMedia"
        bind:checked={model.value.allowOnlyPublicMedia}
      />

      {#snippet footer()}
        {#if model.value.allowOnlyPublicMedia}
          <Notice variant="info" appearance="subtle" size="sm" class="px-4">
            New uploads are added to Explore automatically, and their owners
            cannot remove them. Images that are already private stay private
            until their owner publishes them.
          </Notice>
        {/if}
      {/snippet}
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.enableDeduplication}
      bind:value={model.value.enableDeduplication}
    >
      {#snippet label()}
        Enable Deduplication
      {/snippet}
      {#snippet hint()}
        Detect and reject duplicate images and videos during upload
      {/snippet}
      <Switch
        name="mediaEnableDeduplication"
        bind:checked={model.value.enableDeduplication}
      />

      {#snippet footer()}
        {#if model.value.enableDeduplication}
          <Notice variant="info" appearance="subtle" size="sm" class="px-4">
            Only applies to new uploads. Existing media is not affected.
          </Notice>
        {/if}
      {/snippet}
    </SettingItem>

    <Formats
      options={model.formats}
      defaultValue={model.defaults?.allowedFormats}
      bind:value={model.value.allowedFormats}
      name="Allowed upload formats"
    >
      {#snippet label()}
        Allowed Upload Formats
      {/snippet}
      {#snippet hint()}
        Choose which media formats users may upload. At least one format is
        required.
      {/snippet}
    </Formats>

    <Formats
      options={model.videoFormats}
      defaultValue={model.defaults?.allowedVideoFormats}
      bind:value={model.value.allowedVideoFormats}
      name="Allowed video formats"
    >
      {#snippet label()}
        Allowed Video Formats
      {/snippet}
      {#snippet hint()}
        Choose which video formats users may upload. At least one format is
        required.
      {/snippet}
    </Formats>

    <SettingItem
      defaultValue={model.defaults?.enableLicensing}
      bind:value={model.value.enableLicensing}
    >
      {#snippet label()}
        Enable Licensing
      {/snippet}
      {#snippet hint()}
        Allow users to set licenses on their images and videos (Creative
        Commons, etc.)
      {/snippet}
      <div class="flex justify-end">
        <Switch
          name="mediaEnableLicensing"
          bind:checked={model.value.enableLicensing}
        />
      </div>
    </SettingItem>
  {/snippet}
</SettingsPane>
