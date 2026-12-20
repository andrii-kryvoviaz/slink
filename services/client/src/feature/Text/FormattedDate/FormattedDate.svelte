<script lang="ts">
  import { Time } from '@slink/ui/components/time';

  import { getLocale } from '#lib/utils/date.svelte.js';

  interface Props {
    date: number;
    showTime?: boolean;
  }

  let { date, showTime = true }: Props = $props();

  const stamp = $derived(new Date(date * 1000));

  const format = (value: Date) => {
    const isSameYear = value.getFullYear() === new Date().getFullYear();

    const options: Intl.DateTimeFormatOptions = {
      month: 'short',
      day: 'numeric',
      ...(!isSameYear && { year: 'numeric' }),
      ...(showTime && { hour: 'numeric', minute: 'numeric' }),
    };

    return value.toLocaleDateString(getLocale(), options);
  };
</script>

<span>
  <Time date={stamp} {format} />
</span>
