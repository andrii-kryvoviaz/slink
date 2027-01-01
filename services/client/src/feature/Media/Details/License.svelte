<script lang="ts">
  import { Select } from '@slink/ui/components';

  import type { MediaItem } from '@slink/api/Response';

  import type { License } from '@slink/lib/enum/License';
  import { features } from '@slink/lib/settings';
  import { use } from '@slink/lib/state';
  import { Library } from '@slink/lib/state/entity';

  import { getLicenseLabels } from '../License/license.language';

  interface Props {
    item: MediaItem;
    licenses: License[];
  }

  let { item, licenses }: Props = $props();

  const media = use(Library).item(() => item.id);
  const options = $derived(
    licenses.map(({ id }) => ({
      value: id,
      label: getLicenseLabels(id).title,
    })),
  );
  const selected = $derived(item.media.license?.id ?? '');
  const save = async (id: string) => {
    if (id === selected) return;
    const value = licenses.find((license) => license.id === id);
    if (value) await media.license(value);
  };
</script>

{#if features.licensing && options.length > 0}
  <div>
    <div class="flex items-center gap-2 mb-2">
      <h2 class="text-lg font-semibold text-foreground">License</h2>
      {#if media.license.pending}
        <span class="text-xs text-foreground-muted">Saving...</span>
      {/if}
    </div>
    <p class="text-xs text-foreground-muted mb-3">
      Choose how others can use this media
    </p>
    <Select
      class="w-full"
      items={options}
      bind:value={() => selected, save}
      placeholder="Select a license..."
    />
  </div>
{/if}
