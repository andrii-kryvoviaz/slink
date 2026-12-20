<script lang="ts">
  import { SettingItem, SettingsPane } from '@slink/feature/Settings';
  import { NumberInput } from '@slink/ui/components/input';
  import { Switch } from '@slink/ui/components/switch';

  import { use } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';

  const model = use(Settings).share;
</script>

<SettingsPane {model}>
  {#snippet title()}
    Share
  {/snippet}
  {#snippet description()}
    Configure URL sharing behavior
  {/snippet}

  {#snippet children(errors)}
    <SettingItem
      defaultValue={model.defaults?.enableUrlShortening}
      bind:value={model.value.enableUrlShortening}
    >
      {#snippet label()}
        URL Shortening
      {/snippet}
      {#snippet hint()}
        Generate short URLs when copying image links
      {/snippet}
      <Switch
        name="shareEnableUrlShortening"
        bind:checked={model.value.enableUrlShortening}
      />
    </SettingItem>

    {#if model.value.enableUrlShortening}
      <SettingItem
        defaultValue={model.defaults?.shortUrlLength}
        bind:value={model.value.shortUrlLength}
      >
        {#snippet label()}
          Short URL Length
        {/snippet}
        {#snippet hint()}
          Number of characters in generated short codes (4 to 32)
        {/snippet}
        <NumberInput
          name="shareShortUrlLength"
          min={4}
          max={32}
          bind:value={model.value.shortUrlLength}
          error={errors['share.shortUrlLength']}
          variant="input"
          size="md"
        />
      </SettingItem>
    {/if}
  {/snippet}
</SettingsPane>
