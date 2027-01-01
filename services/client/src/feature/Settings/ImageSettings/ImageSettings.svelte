<script lang="ts">
  import { SettingItem, SettingsPane } from '@slink/feature/Settings';
  import { Notice } from '@slink/feature/Text';
  import { NumberInput } from '@slink/ui/components/input';
  import { Select } from '@slink/ui/components/select';
  import { Switch } from '@slink/ui/components/switch';

  import { features } from '@slink/lib/settings';
  import { find, rank, targets } from '@slink/lib/settings/formats';
  import { use } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';

  const model = use(Settings).image;

  const labels: Record<string, string> = { webp: 'WEBP (Recommended)' };
  const order = ['webp', 'avif'];

  const targetFormatOptions = $derived(
    targets(features.formats)
      .filter(({ target }) => target.lossy)
      .sort((a, b) => rank(order, a.value) - rank(order, b.value))
      .map(({ value, label, extensions }) => ({
        value: extensions[0],
        label: labels[value] ?? label,
      })),
  );

  let targetFormat = $derived.by(() => model.value.targetFormat ?? 'webp');
  const animated = $derived(
    find(features.formats, targetFormat)?.target?.animated ?? true,
  );
</script>

<SettingsPane {model}>
  {#snippet title()}
    Image Settings
  {/snippet}
  {#snippet description()}
    Configure image processing options
  {/snippet}

  {#snippet children(errors)}
    <SettingItem
      defaultValue={model.defaults?.stripExifMetadata}
      bind:value={model.value.stripExifMetadata}
    >
      {#snippet label()}
        Strip EXIF Metadata
      {/snippet}
      {#snippet hint()}
        Automatically remove metadata from uploaded images and videos for
        privacy. Videos also lose their subtitles and chapters.
      {/snippet}
      <Switch
        name="imageStripExifMetadata"
        bind:checked={model.value.stripExifMetadata}
      />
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
            {#if !animated}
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
  {/snippet}
</SettingsPane>
