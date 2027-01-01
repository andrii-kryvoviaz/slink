<script lang="ts">
  import {
    Loader,
    Title as PageTitle,
    ThemePicker,
    ThemePreview,
  } from '@slink/feature/Layout';
  import { getLicenseLabels } from '@slink/feature/Media';
  import { SettingItem, SettingsSection } from '@slink/feature/Settings';
  import { Notice, Subtitle, Title } from '@slink/feature/Text';
  import { Select } from '@slink/ui/components';
  import { Button } from '@slink/ui/components/button';
  import { Switch } from '@slink/ui/components/switch';

  import { enhance } from '$app/forms';
  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import type { UserPreferencesResponse } from '@slink/api/Response';

  import type { User } from '@slink/lib/auth/Type/User';
  import { LandingPage } from '@slink/lib/enum/LandingPage';
  import type { License } from '@slink/lib/enum/License';
  import { features } from '@slink/lib/settings';
  import { Locale } from '@slink/lib/settings/Settings.enums';
  import type { UploadPolicy } from '@slink/lib/settings/UploadPolicy';
  import { themes } from '@slink/lib/settings/themes.svelte';
  import { use } from '@slink/lib/state';

  import type { ActionData } from './$types';
  import { Editor } from './Editor.svelte';

  interface PageData {
    user: User;
    preferences: UserPreferencesResponse | null;
    licenses: License[];
    uploadPolicy: UploadPolicy;
  }

  interface Props {
    form: ActionData;
    data: PageData;
  }

  let { data, form }: Props = $props();

  const formState = use(Editor, {
    get form() {
      return form;
    },
    get preferences() {
      return data.preferences;
    },
  });

  let selectedLicenseInfo = $derived(
    data.licenses.find((l) => l.id === formState.license),
  );

  const visibilityOptions = [
    { value: 'public', label: 'Public' },
    { value: 'private', label: 'Private' },
  ];

  const exifPreferenceOptions = [
    { value: 'default', label: 'Use server default' },
    { value: 'strip', label: 'Always strip' },
    { value: 'keep', label: 'Always keep' },
  ];

  const landingPageOptions = [
    { value: LandingPage.Explore, label: 'Explore' },
    { value: LandingPage.Upload, label: 'Upload' },
  ];

  const localeOptions = [
    { value: Locale.EN, label: /* @wc-ignore */ 'English' },
    { value: Locale.DE, label: /* @wc-ignore */ 'Deutsch' },
    { value: Locale.ES, label: /* @wc-ignore */ 'Español' },
    { value: Locale.FR, label: /* @wc-ignore */ 'Français' },
    { value: Locale.IT, label: /* @wc-ignore */ 'Italiano' },
    { value: Locale.PL, label: /* @wc-ignore */ 'Polski' },
    { value: Locale.UK, label: /* @wc-ignore */ 'Українська' },
    { value: Locale.JA, label: /* @wc-ignore */ '日本語' },
    { value: Locale.ZH, label: /* @wc-ignore */ '中文' },
    { value: Locale.AR, label: /* @wc-ignore */ 'العربية' },
  ];

  const licenseOptions = $derived(
    data.licenses.map((license) => ({
      value: license.id,
      label: getLicenseLabels(license.id).title,
    })),
  );

  const selectedLicenseLabels = $derived(
    selectedLicenseInfo ? getLicenseLabels(selectedLicenseInfo.id) : null,
  );
</script>

<PageTitle name="Preferences" />

<div
  class="flex flex-col w-full max-w-2xl px-6 py-8"
  in:fade={{ duration: 150 }}
>
  <header class="mb-8">
    <Title size="sm">Preferences</Title>
    <Subtitle>Configure your default settings and preferences</Subtitle>
  </header>

  <form
    action="?/updatePreferences"
    method="POST"
    use:enhance={formState.submit}
  >
    {#if formState.submit.message}
      <Notice variant="error" class="mb-5">
        {formState.submit.message}
      </Notice>
    {/if}
    <div class="space-y-8">
      <SettingsSection>
        {#snippet title()}
          Language
        {/snippet}
        <SettingItem>
          {#snippet label()}
            Display Language
          {/snippet}
          {#snippet hint()}
            Choose your preferred language for the interface
          {/snippet}
          <Select
            items={localeOptions}
            bind:value={formState.locale}
            name="display.language"
          />
        </SettingItem>
      </SettingsSection>

      <SettingsSection id="appearance" class="scroll-mt-20">
        {#snippet title()}
          Appearance
        {/snippet}
        <SettingItem>
          {#snippet label()}
            Theme
          {/snippet}
          {#snippet hint()}
            Choose your preferred color theme for the interface
          {/snippet}
          {#snippet footer()}
            <div class="px-4 pb-4">
              <ThemePreview theme={formState.theme} />
            </div>
          {/snippet}
          <ThemePicker
            {themes}
            bind:value={formState.theme}
            name="display.theme"
          />
        </SettingItem>
      </SettingsSection>

      <SettingsSection>
        {#snippet title()}
          Navigation
        {/snippet}
        <SettingItem>
          {#snippet label()}
            Default Landing Page
          {/snippet}
          {#snippet hint()}
            The page to show when you visit the site
          {/snippet}
          <Select
            items={landingPageOptions}
            bind:value={formState.landingPage}
            placeholder="Select a landing page..."
            name="navigation.landingPage"
          />
        </SettingItem>
      </SettingsSection>

      <SettingsSection>
        {#snippet title()}
          Media Uploads
        {/snippet}
        {#if !data.uploadPolicy.allowOnlyPublicMedia}
          <SettingItem>
            {#snippet label()}
              Default Visibility
            {/snippet}
            {#snippet hint()}
              New uploads will be set to public or private by default
            {/snippet}
            <Select
              items={visibilityOptions}
              bind:value={formState.visibility}
              placeholder="Select visibility..."
              name="media.defaultVisibility"
            />
          </SettingItem>
        {/if}

        <SettingItem>
          {#snippet label()}
            EXIF Metadata
          {/snippet}
          {#snippet hint()}
            Override how metadata is stripped from your uploads.
          {/snippet}
          <Select
            items={exifPreferenceOptions}
            bind:value={formState.exifPreference}
            placeholder="Select metadata handling..."
            name="image.stripExifMetadataOverride"
          />
        </SettingItem>

        <SettingItem>
          {#snippet label()}
            Auto-publish API uploads
          {/snippet}
          {#snippet hint()}
            Make uploads from API tools (e.g. ShareX) immediately shareable.
          {/snippet}
          <Switch
            name="media.externalUploadAutoPublish"
            bind:checked={formState.externalUploadAutoPublish}
          />
        </SettingItem>
      </SettingsSection>

      {#if features.licensing}
        <SettingsSection>
          {#snippet title()}
            Media Licensing
          {/snippet}
          <SettingItem>
            {#snippet label()}
              Default License
            {/snippet}
            {#snippet hint()}
              This license will be automatically applied to new uploads
            {/snippet}
            {#snippet footer()}
              {#if selectedLicenseInfo && selectedLicenseLabels}
                <Notice
                  variant="info"
                  appearance="subtle"
                  size="sm"
                  class="px-4"
                >
                  <div class="flex gap-3">
                    <Icon icon="ph:scales" class="w-4 h-4 shrink-0 mt-0.5" />
                    <div class="space-y-1">
                      <p class="font-medium">{selectedLicenseLabels.title}</p>
                      <p class="text-xs opacity-75">
                        {selectedLicenseLabels.description}
                      </p>
                      {#if selectedLicenseInfo.url}
                        <a
                          href={selectedLicenseInfo.url}
                          target="_blank"
                          rel="noopener noreferrer"
                          class="inline-flex items-center gap-1 text-xs hover:underline"
                        >
                          <span>Learn more</span>
                          <Icon
                            icon="heroicons:arrow-top-right-on-square"
                            class="w-3 h-3"
                          />
                        </a>
                      {/if}
                    </div>
                  </div>
                </Notice>
              {/if}
            {/snippet}
            <Select
              items={licenseOptions}
              bind:value={formState.license}
              placeholder="Select a license..."
              name="license.default"
            />
          </SettingItem>

          <SettingItem>
            {#snippet label()}
              Sync to existing media
            {/snippet}
            {#snippet hint()}
              Apply this license to all your existing images and videos
            {/snippet}
            <Switch
              name="license.syncToMedia"
              bind:checked={formState.syncToMedia}
            />
          </SettingItem>
        </SettingsSection>
      {/if}
    </div>

    <div class="flex items-center justify-end gap-3 pt-4">
      {#if formState.submit.pending}
        <div class="flex items-center gap-2 text-sm text-foreground-muted">
          <Loader variant="minimal" size="xs" />
          <span>Saving...</span>
        </div>
      {/if}

      <Button
        type="submit"
        variant="soft-blue"
        rounded="full"
        size="sm"
        disabled={formState.submit.pending}
      >
        Save Changes
      </Button>
    </div>
  </form>
</div>
