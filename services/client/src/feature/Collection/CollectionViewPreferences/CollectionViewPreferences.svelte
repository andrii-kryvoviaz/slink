<script lang="ts">
  import { Button } from '@slink/ui/components/button';
  import { Overlay } from '@slink/ui/components/popover';
  import {
    ToggleGroup,
    type ToggleGroupOption,
  } from '@slink/ui/components/toggle-group';

  import Icon from '@iconify/svelte';

  import type {
    CollectionLoadStrategy,
    CollectionsState,
  } from '@slink/lib/settings/UserSettings.svelte';

  interface Props {
    value: CollectionsState;
    pageSizeOptions?: number[];
    onChange: (next: CollectionsState) => void;
  }

  let { value, pageSizeOptions = [12, 24, 48, 96], onChange }: Props = $props();

  const sizes = $derived(
    pageSizeOptions.map((value) => ({ value, label: String(value) })),
  );
  const strategies: ToggleGroupOption<CollectionLoadStrategy>[] = [
    { value: 'load_more', label: 'Load more', icon: 'ph:plus-circle' },
    { value: 'infinite_scroll', label: 'Infinite', icon: 'ph:infinity' },
  ];

  let open = $state(false);

  const setPageSize = (size: number) => {
    if (size === value.pageSize) return;
    onChange({ ...value, pageSize: size });
  };

  const setLoadStrategy = (strategy: CollectionLoadStrategy) => {
    if (strategy === value.loadStrategy) return;
    onChange({ ...value, loadStrategy: strategy });
  };
</script>

<Overlay
  bind:open
  variant="floating"
  rounded="xl"
  size="none"
  contentProps={{ align: 'end', side: 'bottom', sideOffset: 8 }}
>
  {#snippet trigger()}
    <Button
      variant="glass"
      size="sm"
      rounded="full"
      justify="center"
      title="View preferences"
      aria-label="View preferences"
    >
      {#snippet leftIcon()}
        <span
          class="inline-flex transition-transform duration-200"
          class:rotate-180={open}
        >
          <Icon icon="ph:caret-down" class="h-4 w-4" />
        </span>
      {/snippet}
    </Button>
  {/snippet}

  <div class="w-64 p-3 space-y-4">
    <div class="space-y-2">
      <p
        class="text-xs font-medium uppercase tracking-wide text-foreground-muted"
      >
        Items per page
      </p>
      <ToggleGroup
        aria-label="Items per page"
        className="w-full"
        variant="primary"
        fill
        size="sm"
        options={sizes}
        value={value.pageSize}
        onValueChange={setPageSize}
      />
    </div>

    <div class="space-y-2">
      <p
        class="text-xs font-medium uppercase tracking-wide text-foreground-muted"
      >
        Load strategy
      </p>
      <ToggleGroup
        aria-label="Load strategy"
        className="w-full"
        variant="primary"
        fill
        size="sm"
        options={strategies}
        value={value.loadStrategy}
        onValueChange={setLoadStrategy}
      />
    </div>
  </div>
</Overlay>
