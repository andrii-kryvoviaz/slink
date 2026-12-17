<script lang="ts">
  import { Select } from '@slink/ui/components';

  import type { License } from '@slink/lib/enum/License';
  import { use } from '@slink/lib/state';
  import { Images } from '@slink/lib/state/entity';

  import { getLicenseLabels } from './license.language';

  interface Props {
    imageId: string;
    license?: string | null;
    licenses: License[];
    licensingEnabled: boolean;
    on?: {
      licenseSaved?: (license: string) => void;
    };
  }

  let {
    imageId,
    license = null,
    licenses,
    licensingEnabled,
    on,
  }: Props = $props();

  const image = use(Images).item(() => imageId);
  const options = $derived(
    licenses.map(({ id }) => ({
      value: id,
      label: getLicenseLabels(id).title,
    })),
  );
  const selected = $derived(image.licenseId ?? license ?? '');
  const save = async (id: string) => {
    if (id === selected) return;
    const value = licenses.find((license) => license.id === id);
    if (value && (await image.license(value))) on?.licenseSaved?.(id);
  };
</script>

{#if licensingEnabled && options.length > 0}
  <div>
    <div class="flex items-center gap-2 mb-2">
      <h2 class="text-lg font-semibold text-foreground">License</h2>
      {#if image.pending}
        <span class="text-xs text-foreground-muted">Saving...</span>
      {/if}
    </div>
    <p class="text-xs text-foreground-muted mb-3">
      Choose how others can use this image
    </p>
    <Select
      class="w-full"
      items={options}
      bind:value={() => selected, save}
      placeholder="Select a license..."
    />
  </div>
{/if}
