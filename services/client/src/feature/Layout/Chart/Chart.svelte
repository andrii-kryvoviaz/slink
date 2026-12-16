<script lang="ts">
  import type { ChartNormalizer, ChartOptions } from '@slink/feature/Layout';
  import { AreaChart, RadialBarChart } from '@slink/feature/Layout';
  import type { ApexOptions } from 'apexcharts';
  import type ApexCharts from 'apexcharts';
  import { twMerge } from 'tailwind-merge';

  import { deepMerge } from '#lib/utils/object/deepMerge.js';

  import { Preferences } from '@slink/lib/settings/UserSettings.svelte';
  import { use } from '@slink/lib/state';

  interface Props {
    class?: string;
    options: ChartOptions;
  }

  let { options, ...props }: Props = $props();

  const settings = use(Preferences);

  let defaultOptions: ChartOptions = {
    chart: {
      height: '100%',
      width: '100%',
      type: 'area',
      toolbar: {
        show: false,
      },
      zoom: {
        enabled: false,
      },
      background: 'transparent',
    },
    tooltip: {
      x: {
        show: false,
      },
    },
    dataLabels: {
      enabled: false,
    },
    stroke: {
      width: 0,
    },
    grid: {
      show: false,
    },
    legend: {
      show: true,
      position: 'bottom',
      horizontalAlign: 'center',
      fontSize: '14px',
      markers: {
        size: 7,
        strokeWidth: 0,
        offsetX: -5,
      },
      itemMargin: {
        horizontal: 10,
        vertical: 10,
      },
    },
    xaxis: {
      labels: {
        trim: true,
        rotateAlways: true,
        hideOverlappingLabels: true,
      },
      axisBorder: {
        show: false,
      },
      axisTicks: {
        show: false,
      },
      tooltip: {
        enabled: false,
      },
    },
    yaxis: {
      show: false,
    },
    series: [],
  };

  const supportedCharts: { [key: string]: new () => ChartNormalizer } = {
    area: AreaChart,
    radialBar: RadialBarChart,
  };

  const getChartNormalizer = (type: string): ChartNormalizer | null => {
    const ChartNormalizer = supportedCharts[type];

    if (!ChartNormalizer) {
      return null;
    }

    return new ChartNormalizer();
  };

  const SERIES_UTILITIES = [
    'text-chart-1',
    'text-chart-2',
    'text-chart-3',
    'text-chart-4',
    'text-chart-5',
  ];

  const toHex = (context: CanvasRenderingContext2D, color: string): string => {
    context.fillStyle = color;
    context.fillRect(0, 0, 1, 1);

    const [red, green, blue] = context.getImageData(0, 0, 1, 1).data;
    return `#${[red, green, blue].map((channel) => channel.toString(16).padStart(2, '0')).join('')}`;
  };

  const resolveSeriesColors = (
    node: HTMLElement,
    utilities: string[],
  ): string[] => {
    const probe = document.createElement('span');
    probe.style.display = 'none';
    node.appendChild(probe);

    const context = document.createElement('canvas').getContext('2d');
    const colors = utilities.map((utility) => {
      probe.className = utility;
      const color = getComputedStyle(probe).color;
      return context ? toHex(context, color) : color;
    });

    probe.remove();
    return colors;
  };

  function render(node: HTMLElement, initial: ChartOptions) {
    let latest = initial;
    let instance: ApexCharts | undefined;
    let ready = false;
    let disposed = false;

    const paint = (value: ChartOptions): ApexOptions => ({
      ...value,
      colors: resolveSeriesColors(
        node,
        value.seriesClasses ?? SERIES_UTILITIES,
      ),
    });

    async function start() {
      const Chart = (await import('apexcharts')).default;
      if (disposed) return;
      const options = latest;
      const current = new Chart(node, paint(options));
      instance = current;
      await current.render();
      if (disposed) {
        current.destroy();
        return;
      }
      ready = true;
      if (latest !== options) await current.updateOptions(paint(latest));
    }

    void start();

    return {
      update(value: ChartOptions) {
        latest = value;
        if (ready && instance) void instance.updateOptions(paint(latest));
      },
      destroy() {
        disposed = true;
        if (ready && instance) instance.destroy();
      },
    };
  }

  const classes = twMerge('w-full', props.class ?? '');

  const handleOptionsChange = (
    options: ChartOptions,
    mode: 'dark' | 'light',
  ) => {
    let chartOptions = deepMerge(defaultOptions, options);

    if (chartOptions.chart?.type) {
      const chartType = chartOptions.chart.type;
      const chartNormalizer = getChartNormalizer(chartType);

      if (chartNormalizer) {
        chartOptions = chartNormalizer.normalize(chartOptions);
      }
    }

    chartOptions.theme = { mode };

    return chartOptions;
  };

  let chartOptions = $derived(
    handleOptionsChange(options, settings().dark ? 'dark' : 'light'),
  );
</script>

<div use:render={chartOptions} class={classes}></div>
