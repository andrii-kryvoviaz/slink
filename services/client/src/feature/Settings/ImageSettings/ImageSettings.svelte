<script lang="ts">
  import { SettingItem, SettingsPane } from '@slink/feature/Settings';
  import { Notice } from '@slink/feature/Text';
  import { FileSizeInput, NumberInput } from '@slink/ui/components/input';
  import { Select } from '@slink/ui/components/select';
  import { Switch } from '@slink/ui/components/switch';
  import { TogglePills } from '@slink/ui/components/toggle-pills';

  import { use } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';

  const model = use(Settings).image;

  const targetFormatOptions = [
    { value: 'webp', label: 'WEBP (Recommended)' },
    { value: 'avif', label: 'AVIF' },
    { value: 'jpg', label: 'JPEG' },
  ];

  let targetFormat = $derived.by(() => model.value.targetFormat ?? 'webp');
</script>

<SettingsPane {model}>
  {#snippet title()}
    Image Settings
  {/snippet}
  {#snippet description()}
    Configure image upload limits and processing options
  {/snippet}

  {#snippet children(errors)}
    <SettingItem
      defaultValue={model.defaults?.maxSize}
      bind:value={model.value.maxSize}
    >
      {#snippet label()}
        Maximum Image Size
      {/snippet}
      {#snippet hint()}
        Set the maximum size limit for image uploads
      {/snippet}
      <FileSizeInput
        name="imageMaxSize"
        bind:value={model.value.maxSize}
        error={errors['image.maxSize']}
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
        name="imageChunkSize"
        bind:value={model.value.chunkSize}
        error={errors['image.chunkSize']}
      />
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.stripExifMetadata}
      bind:value={model.value.stripExifMetadata}
    >
      {#snippet label()}
        Strip EXIF Metadata
      {/snippet}
      {#snippet hint()}
        Automatically remove metadata from uploaded images for privacy
      {/snippet}
      <Switch
        name="imageStripExifMetadata"
        bind:checked={model.value.stripExifMetadata}
      />
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.allowOnlyPublicImages}
      bind:value={model.value.allowOnlyPublicImages}
    >
      {#snippet label()}
        Allow Only Public Images
      {/snippet}
      <Switch
        name="imageAllowOnlyPublicImages"
        bind:checked={model.value.allowOnlyPublicImages}
      />

      {#snippet footer()}
        {#if model.value.allowOnlyPublicImages}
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
        Enable Image Deduplication
      {/snippet}
      {#snippet hint()}
        Detect and reject duplicate images during upload
      {/snippet}
      <Switch
        name="imageEnableDeduplication"
        bind:checked={model.value.enableDeduplication}
      />

      {#snippet footer()}
        {#if model.value.enableDeduplication}
          <Notice variant="info" appearance="subtle" size="sm" class="px-4">
            Only applies to new uploads. Existing images are not affected.
          </Notice>
        {/if}
      {/snippet}
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.compressionQuality}
      bind:value={model.value.compressionQuality}
    >
      {#snippet label()}
        Compression Quality
      {/snippet}
      {#snippet hint()}
        Quality level for lossy image compression (1-100). Used during format
        conversion if target format supports it
      {/snippet}
      <NumberInput
        name="imageCompressionQuality"
        bind:value={model.value.compressionQuality}
        error={errors['image.compressionQuality']}
        min={1}
        max={100}
        step={1}
      />
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.allowedFormats}
      defaultLabel="Default"
      bind:value={model.value.allowedFormats}
      layout="stacked"
    >
      {#snippet label()}
        Allowed Upload Formats
      {/snippet}
      {#snippet hint()}
        Choose which media formats users may upload. At least one format is
        required.
      {/snippet}
      <TogglePills
        options={model.options}
        bind:value={model.selected}
        minItems={1}
        aria-label="Allowed upload formats"
      />
    </SettingItem>

    <SettingItem
      defaultValue={model.defaults?.forceFormatConversion}
      bind:value={model.value.forceFormatConversion}
    >
      {#snippet label()}
        Force Format Conversion
      {/snippet}
      {#snippet hint()}
        Automatically convert all uploaded images to a specific format
      {/snippet}
      <Switch
        name="imageForceFormatConversion"
        bind:checked={model.value.forceFormatConversion}
      />
    </SettingItem>

    {#if model.value.forceFormatConversion}
      <SettingItem
        defaultValue={model.defaults?.targetFormat}
        bind:value={model.value.targetFormat}
      >
        {#snippet label()}
          Target Format
        {/snippet}
        {#snippet hint()}
          Format to convert uploaded images to
        {/snippet}
        <Select
          items={targetFormatOptions}
          value={targetFormat}
          onValueChange={(value: string) => {
            model.value.targetFormat = value;
          }}
          placeholder="Select format"
        />
      </SettingItem>

      <SettingItem
        defaultValue={model.defaults?.convertAnimatedImages}
        bind:value={model.value.convertAnimatedImages}
      >
        {#snippet label()}
          Convert Animated Images
        {/snippet}
        {#snippet hint()}
          Include animated images (GIF, animated WebP/AVIF) in conversion
        {/snippet}
        <Switch
          name="imageConvertAnimatedImages"
          bind:checked={model.value.convertAnimatedImages}
        />

        {#snippet footer()}
          <Notice variant="warning" appearance="subtle" size="sm" class="px-4">
            Processing animated images is CPU-intensive and may slow down
            uploads.
          </Notice>
          {#if model.value.convertAnimatedImages}
            {#if model.value.targetFormat !== 'webp'}
              <Notice
                variant="warning"
                appearance="subtle"
                size="sm"
                class="px-4"
              >
                Converting to {model.value.targetFormat?.toUpperCase()} will result
                in loss of animation.
              </Notice>
            {/if}
          {/if}
        {/snippet}
      </SettingItem>
    {/if}

    <SettingItem
      defaultValue={model.defaults?.enableLicensing}
      bind:value={model.value.enableLicensing}
    >
      {#snippet label()}
        Enable Licensing
      {/snippet}
      {#snippet hint()}
        Allow users to set licenses on their images (Creative Commons, etc.)
      {/snippet}
      <div class="flex justify-end">
        <Switch
          name="imageEnableLicensing"
          bind:checked={model.value.enableLicensing}
        />
      </div>
    </SettingItem>
  {/snippet}
</SettingsPane>
