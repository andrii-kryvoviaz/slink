<script lang="ts">
  import type { HTMLTimeAttributes } from 'svelte/elements';

  import { Mounted } from '@slink/utils/ui/mounted.svelte';

  type Props = Omit<HTMLTimeAttributes, 'datetime' | 'children'> & {
    date: Date;
    format: (date: Date) => string;
  };

  let { date, format, ...rest }: Props = $props();

  const mounted = new Mounted();
</script>

<time {...rest} datetime={date.toISOString()}>
  {#if mounted.current}{format(date)}{:else}&nbsp;{/if}
</time>
