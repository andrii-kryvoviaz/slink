<script lang="ts">
  import { ApiClient } from '@slink/api';
  import { RefreshButton } from '@slink/feature/Action';
  import { Card, Loader } from '@slink/feature/Layout';
  import { Chart, type ChartOptions } from '@slink/feature/Layout';
  import { Select } from '@slink/ui/components';

  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import { resource } from '@slink/lib/state/core/resource.svelte';

  import { getIntervalLabel } from './analytics.language';

  let interval = $state('current_year');
  const analytics = resource(
    () => interval,
    (_signal, dateInterval) =>
      ApiClient.analytics.getImageAnalytics({ dateInterval }),
  );

  const options: ChartOptions | undefined = $derived.by(() => {
    const item = analytics.value;
    if (!item) return;
    return {
      series: [
        { name: 'Uploads', data: item.data.map((entry) => entry.count) },
      ],
      xaxis: {
        categories: item.data.map((entry) => entry.date),
        tickAmount: 10,
      },
    };
  });

  const handleFetch = () => {
    void analytics.refresh();
  };

  const isEmpty = $derived(analytics.value?.data.length === 0);
  const availableIntervals = $derived(
    analytics.value?.availableIntervals ?? null,
  );
</script>

<Card class="h-full" variant="enhanced" rounded="xl" shadow="lg">
  <div class="flex items-center justify-between">
    <p class="text-lg font-semibold text-foreground">Uploads</p>
    <div class="flex items-center gap-2">
      <RefreshButton
        size="sm"
        loading={analytics.pending}
        onclick={handleFetch}
      />
      {#if availableIntervals}
        <Select
          type="single"
          class="min-w-fit"
          size="sm"
          items={Object.keys(availableIntervals).map((value) => ({
            value,
            label: getIntervalLabel(value),
          }))}
          bind:value={interval}
        />
      {/if}
    </div>
  </div>

  {#if isEmpty}
    <div
      class="flex flex-col items-center justify-center py-12 text-center"
      in:fade={{ duration: 200 }}
    >
      <div
        class="w-14 h-14 bg-muted rounded-full flex items-center justify-center mb-4"
      >
        <Icon
          icon="heroicons:chart-bar"
          class="w-7 h-7 text-foreground-subtle"
        />
      </div>
      <h3 class="text-base font-medium text-foreground mb-1">No uploads yet</h3>
      <p class="text-sm text-foreground-muted max-w-xs">
        Upload data will appear here once images are added
      </p>
    </div>
  {:else if options}
    <Chart {options} />
  {:else if analytics.failed}
    <p role="alert">Could not load analytics</p>
  {:else}
    <Loader variant="minimal" size="sm" />
  {/if}
</Card>
