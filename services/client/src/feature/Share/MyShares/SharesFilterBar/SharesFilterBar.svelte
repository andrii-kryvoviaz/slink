<script lang="ts">
  import * as Filter from '@slink/ui/components/filter';
  import { Select } from '@slink/ui/components/select';

  import type {
    ShareExpiryFilter,
    ShareListQuery,
    ShareProtectionFilter,
  } from '@slink/api/Response/Share/ShareListItemResponse';

  import type { Filters } from '@slink/lib/state/feed/shares.svelte';

  interface Props {
    filters: Filters;
    active: number;
    onChange: <K extends keyof Filters>(key: K, value: Filters[K]) => void;
    onClear: () => void;
  }

  let { filters, active, onChange, onClear }: Props = $props();

  const expiryOptions: {
    value: ShareExpiryFilter;
    label: string;
    icon?: string;
  }[] = [
    { value: 'any', label: 'Any expiry', icon: 'heroicons:squares-2x2' },
    { value: 'hasExpiry', label: 'Has expiry', icon: 'heroicons:clock' },
    { value: 'expired', label: 'Expired', icon: 'heroicons:x-circle' },
    { value: 'noExpiry', label: 'No expiry', icon: 'heroicons:minus-circle' },
  ];

  const protectionOptions: {
    value: ShareProtectionFilter;
    label: string;
    icon?: string;
  }[] = [
    { value: 'any', label: 'Any protection', icon: 'heroicons:squares-2x2' },
    {
      value: 'passwordProtected',
      label: 'Password protected',
      icon: 'heroicons:lock-closed',
    },
    { value: 'noPassword', label: 'No password', icon: 'heroicons:lock-open' },
  ];

  const types: Record<
    NonNullable<ShareListQuery['type']>,
    { label: string; icon: string }
  > = {
    all: { label: 'All types', icon: 'heroicons:rectangle-stack' },
    image: { label: 'Images', icon: 'heroicons:photo' },
    collection: { label: 'Collections', icon: 'heroicons:folder' },
    video: { label: 'Videos', icon: 'heroicons:film' },
  };
  const typeOptions = Object.entries(types).map(([value, option]) => ({
    value,
    ...option,
  }));
</script>

<div class="relative">
  <Filter.Container variant="neon">
    <Filter.Group direction="responsive" breakpoint="lg" gap="md" grow>
      <Filter.Group grow>
        <Filter.Icon icon="lucide:search" variant="neon" />
        <Filter.Field
          value={filters.search}
          onValueChange={(value) => onChange('search', value)}
          placeholder="Search shares..."
          hideIcon={true}
        />
      </Filter.Group>

      <Filter.Divider class="hidden lg:block h-6" />

      <Filter.Group direction="responsive" breakpoint="sm" gap="sm">
        <Select
          type="single"
          value={filters.expiry}
          items={expiryOptions}
          onValueChange={(value) =>
            onChange('expiry', value as ShareExpiryFilter)}
          size="sm"
          class="w-full sm:w-40"
        />

        <Select
          type="single"
          value={filters.protection}
          items={protectionOptions}
          onValueChange={(value) =>
            onChange('protection', value as ShareProtectionFilter)}
          size="sm"
          class="w-full sm:w-44"
        />

        <Select
          type="single"
          value={filters.type}
          items={typeOptions}
          onValueChange={(value) =>
            onChange('type', value as NonNullable<ShareListQuery['type']>)}
          size="sm"
          class="w-full sm:w-40"
        />
      </Filter.Group>
    </Filter.Group>
  </Filter.Container>

  <Filter.Summary count={active} visible={active > 0} {onClear}>
    {#snippet extras()}
      {#if filters.search.length > 0}
        <Filter.Divider class="hidden sm:block h-3.5" />
        <Filter.Chip icon="lucide:search">
          "{filters.search}"
        </Filter.Chip>
      {/if}
    {/snippet}
  </Filter.Summary>
</div>
