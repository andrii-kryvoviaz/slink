<script lang="ts" generics="T">
  import { arrange } from '@slink/feature/Layout/Masonry/arrange';
  import { type Snippet, onDestroy } from 'svelte';
  import { tv } from 'tailwind-variants';

  import { on } from 'svelte/events';
  import { SvelteMap } from 'svelte/reactivity';

  type Breakpoint = 'xs' | 'sm' | 'md' | 'lg' | 'xl';
  type BreakpointColumns = Partial<Record<Breakpoint, number>>;

  type MasonryItem = T & { id: string };

  interface Props {
    items: MasonryItem[];
    columns?: BreakpointColumns;
    class?: string;
    itemTemplate: Snippet<[MasonryItem]>;
  }

  const grid = tv({
    base: 'masonry grid items-start supports-[display:grid-lanes]:[display:grid-lanes] border-box gap-5 grid-cols-[repeat(var(--columns),minmax(0,1fr))] [--columns:var(--xs)] sm:[--columns:var(--sm)] md:[--columns:var(--md)] lg:[--columns:var(--lg)] xl:[--columns:var(--xl)]',
  });

  let {
    items,
    columns = {
      xs: 1,
      md: 2,
      xl: 3,
    },
    class: className,
    itemTemplate,
  }: Props = $props();

  const counts = $derived.by(() => {
    const xs = columns.xs ?? 1;
    const sm = columns.sm ?? xs;
    const md = columns.md ?? sm;
    const lg = columns.lg ?? md;
    const xl = columns.xl ?? lg;
    return { xs, sm, md, lg, xl };
  });

  const heights = new SvelteMap<string, number>();
  const pending = new Map<string, number>();
  let frame: number | undefined;
  let geometry = $state({ columns: 0, gap: 0 });
  const positions = $derived.by(() => {
    if (!geometry.columns) return [];

    const measured = [];
    for (const item of items) {
      const height = heights.get(item.id);
      if (height === undefined) break;
      measured.push(height);
    }
    return arrange(measured, geometry.columns, geometry.gap);
  });

  function measure(id: string, rect: DOMRectReadOnly | null | undefined) {
    if (!rect || !geometry.columns) return;

    pending.set(id, rect.height);
    frame ??= requestAnimationFrame(() => {
      frame = undefined;
      for (const [id, height] of pending) heights.set(id, height);
      pending.clear();
    });
  }

  function release(id: string) {
    return () => () => {
      pending.delete(id);
      heights.delete(id);
    };
  }

  onDestroy(() => {
    if (frame !== undefined) cancelAnimationFrame(frame);
  });

  function layout(_counts: typeof counts) {
    return (node: HTMLDivElement) => {
      if (CSS.supports('display', 'grid-lanes')) return;

      function measure() {
        const style = getComputedStyle(node);
        const columns = Number(style.getPropertyValue('--columns'));
        if (!Number.isInteger(columns) || columns < 1) return;
        const gap = Number.parseFloat(style.rowGap) || 0;
        geometry = { columns, gap };
      }

      measure();
      return on(window, 'resize', measure);
    };
  }
</script>

<div
  class={grid({ class: className })}
  {@attach layout(counts)}
  style:--xs={counts.xs}
  style:--sm={counts.sm}
  style:--md={counts.md}
  style:--lg={counts.lg}
  style:--xl={counts.xl}
>
  {#each items as item, index (item.id)}
    {@const id = item.id}
    <div
      class="masonry-item min-w-0"
      bind:contentRect={null, (rect) => measure(id, rect)}
      {@attach release(id)}
      style:grid-area={positions[index]?.area}
      style:margin-block-start={positions[index]?.offset}
    >
      {@render itemTemplate(item)}
    </div>
  {/each}
</div>
