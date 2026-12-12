<script lang="ts">
  import { Time } from '@slink/ui/components/time';

  import {
    formatDateTime,
    formatRecentTime,
    minuteClock,
  } from '#lib/utils/date.svelte.js';

  import { notificationTime } from './NotificationTime.theme';

  interface Props {
    timestamp: number;
    class?: string;
  }

  let { timestamp, class: className }: Props = $props();

  const createdAt = $derived(new Date(timestamp * 1000));

  const format = (date: Date) => formatRecentTime(date, minuteClock.now);
</script>

<Time
  date={createdAt}
  {format}
  title={formatDateTime(createdAt)}
  class={notificationTime({ class: className })}
/>
