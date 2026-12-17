<script lang="ts">
  import { SettingItem, SettingsPane } from '@slink/feature/Settings';
  import { FilePickerButton } from '@slink/ui/components/file-picker-button';
  import { Input } from '@slink/ui/components/input';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';
  import { submission } from '@slink/lib/state/core/submit.svelte';

  import { LogoUpload } from './LogoUpload.svelte';

  const model = use(Settings).customization;

  const defaultLogoUrl = '/favicon.svg';

  const logoUpload = new LogoUpload(model.value.logoUrl || defaultLogoUrl);

  const pick = submission((file: File) => logoUpload.upload(file), {
    success: (url) => {
      if (url) model.value.logoUrl = url;
    },
  });

  $effect(() => {
    logoUpload.schedulePreview(model.value.logoUrl || defaultLogoUrl);
  });
</script>

<SettingsPane {model}>
  {#snippet title()}
    Customization
  {/snippet}
  {#snippet description()}
    Name and brand your Slink instance.
  {/snippet}

  {#snippet children(errors)}
    <SettingItem
      layout="stacked"
      defaultValue={model.defaults?.siteName}
      bind:value={model.value.siteName}
    >
      {#snippet label()}
        Site Name
      {/snippet}
      {#snippet hint()}
        The public name of your instance.
      {/snippet}
      <Input
        name="customizationSiteName"
        bind:value={model.value.siteName}
        placeholder="Slink"
        maxlength={64}
        variant="modern"
        size="md"
        rounded="lg"
        error={errors['customization.siteName']}
      />
    </SettingItem>

    <SettingItem
      layout="stacked"
      defaultValue={model.defaults?.siteDescription}
      bind:value={model.value.siteDescription}
    >
      {#snippet label()}
        Site Description
      {/snippet}
      {#snippet hint()}
        A short tagline describing your instance.
      {/snippet}
      <Input
        name="customizationSiteDescription"
        bind:value={model.value.siteDescription}
        placeholder="Fast and secure image sharing service"
        maxlength={255}
        variant="modern"
        size="md"
        rounded="lg"
        error={errors['customization.siteDescription']}
      />
    </SettingItem>

    <SettingItem
      layout="stacked"
      defaultValue={model.defaults?.logoUrl}
      bind:value={model.value.logoUrl}
    >
      {#snippet label()}
        Logo URL
      {/snippet}
      {#snippet hint()}
        Link to your own logo image. Leave empty to use the default.
      {/snippet}
      <div class="flex items-start gap-3">
        <div class="flex-1">
          <Input
            name="customizationLogoUrl"
            inputmode="url"
            bind:value={model.value.logoUrl}
            placeholder="https://example.com/logo.png"
            variant="modern"
            size="md"
            rounded="lg"
            class="pr-24"
            error={logoUpload.error || errors['customization.logoUrl']}
          >
            <div class="absolute inset-y-0 right-1 flex items-center">
              <FilePickerButton
                variant="ghost"
                size="xs"
                rounded="md"
                accept="image/png,image/jpeg,image/webp,image/gif,image/svg+xml"
                disabled={logoUpload.uploading}
                onPick={pick}
              >
                <Icon icon="ph:upload-simple" class="h-4 w-4" />
                Upload
              </FilePickerButton>
            </div>
          </Input>
        </div>
        {#if logoUpload.previewError && !logoUpload.showLoader}
          <div
            class="flex h-9 shrink-0 items-center gap-1.5 rounded-lg border border-border bg-background px-3 text-xs text-foreground-muted"
          >
            <Icon icon="ph:image-broken" class="h-4 w-4" />
            <span>Couldn't load this image</span>
          </div>
        {:else}
          <div class="relative h-9 w-9 shrink-0">
            <img
              src={logoUpload.previewUrl}
              alt="Logo preview"
              class="h-9 w-9 rounded-lg border border-border bg-background object-contain p-1"
              onload={() => logoUpload.onPreviewLoaded()}
              onerror={() => logoUpload.onPreviewError()}
            />
            {#if logoUpload.showLoader}
              <div
                class="absolute inset-0 flex items-center justify-center rounded-lg border border-border bg-background"
              >
                <Icon
                  icon="lucide:loader-2"
                  class="h-4 w-4 animate-spin text-foreground-muted"
                />
              </div>
            {/if}
          </div>
        {/if}
      </div>
    </SettingItem>
  {/snippet}
</SettingsPane>
