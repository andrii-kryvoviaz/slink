<script lang="ts">
  import { dismiss } from '#lib/utils/time/dismiss.svelte.js';
  import Icon from '@iconify/svelte';

  import type { Status } from '@slink/lib/state/entity/writer.svelte';

  import { icons, status as statusTheme } from '../share.theme';

  interface Props {
    status: Status;
  }

  let { status }: Props = $props();

  const saved = dismiss(() => status === 'saved', 2000);

  const titles = $derived({
    saving: 'Saving',
    error: 'Could not save',
    saved: 'Saved',
  } satisfies Record<NonNullable<Status>, string>);

  const theme = $derived(
    statusTheme({
      kind: status ?? undefined,
      spinning: status === 'saving',
    }),
  );
</script>

{#if status !== null && !saved.done}
  <span class={theme.line()} aria-live="polite" title={titles[status]}>
    <Icon icon={icons[status]} class={theme.icon()} />
  </span>
{/if}
