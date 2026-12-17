<script lang="ts">
  import { Select } from '@slink/ui/components';

  import type { OAuthProviderDetails } from '@slink/api/Resources/OAuthResource';

  import { use } from '@slink/lib/state';
  import { Settings } from '@slink/lib/state/SettingsPage.svelte';

  interface Props {
    providers: OAuthProviderDetails[];
  }

  let { providers }: Props = $props();
  const settings = use(Settings).user;

  const NONE = 'none';

  const enabledProviders = $derived(
    providers.filter((provider) => provider.enabled),
  );
  const pick = (value: string) => {
    let next: string | null = value;
    if (value === NONE) next = null;
    void settings.setRedirect(next);
  };
</script>

{#if enabledProviders.length > 0}
  <div
    class="flex items-center justify-between gap-4 sm:gap-6 px-4 py-3.5 bg-muted-soft"
  >
    <div class="min-w-0 flex-1">
      <h3 class="text-sm font-medium text-foreground">Auto-redirect</h3>
      <p class="text-xs text-foreground-muted mt-0.5">
        Skip the login page and send visitors to this provider
      </p>
    </div>
    <div class="shrink-0">
      <Select
        items={[
          { value: NONE, label: 'None' },
          ...enabledProviders.map((provider) => ({
            value: provider.id,
            label: provider.name,
          })),
        ]}
        value={settings.redirect ?? NONE}
        onValueChange={pick}
        placeholder="Select provider"
        busy={settings.pending}
      />
    </div>
  </div>
{/if}
