<script lang="ts">
  import { ApiClient } from '@slink/api';
  import { RefreshButton } from '@slink/feature/Action';
  import { Card, Loader } from '@slink/feature/Layout';
  import { Chart, type ChartOptions } from '@slink/feature/Layout';

  import { plural } from '#lib/utils/i18n/index.js';

  import { resource } from '@slink/lib/state/core/resource.svelte';

  import { getTotalLabel, getUserStatusLabel } from './analytics.language';

  const analytics = resource(
    () => undefined,
    () => ApiClient.analytics.getUserAnalytics(),
  );

  const options: ChartOptions | undefined = $derived.by(() => {
    const value = analytics.value;
    if (!value) return;
    return {
      labelFormatter: (value) => plural(Number(value), ['# User', '# Users']),
      totalLabel: getTotalLabel(),
      chart: { type: 'radialBar', height: '95%' },
      seriesClasses: ['text-info', 'text-chart-2', 'text-foreground-muted'],
      series: Object.values(value).filter((value) => value > 0),
      labels: Object.keys(value).map((key) => getUserStatusLabel(key)),
    };
  });

  const run = analytics.run;
</script>

<Card class="h-full" variant="enhanced" rounded="xl" shadow="lg">
  <div class="flex items-center justify-between">
    <p class="text-lg font-semibold text-foreground">Users</p>
    <RefreshButton size="sm" loading={analytics.pending} onclick={run} />
  </div>

  {#if options}
    <Chart {options} />
  {:else if analytics.failed}
    <p role="alert">Could not load analytics</p>
  {:else}
    <Loader variant="minimal" size="sm" />
  {/if}
</Card>
