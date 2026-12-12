<script lang="ts">
  import { IsMounted } from 'runed';

  import type { HTMLTimeAttributes } from 'svelte/elements';

  type Props = Omit<HTMLTimeAttributes, 'datetime' | 'children'> & {
    date: Date;
    format: (date: Date) => string;
  };

  let { date, format, ...rest }: Props = $props();

  const mounted = new IsMounted();
</script>

<time {...rest} datetime={date.toISOString()}>
  {#if mounted.current}{format(date)}{:else}&nbsp;{/if}
</time>
