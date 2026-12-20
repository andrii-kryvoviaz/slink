<script lang="ts">
  import { Time } from '@slink/ui/components/time';

  import { formatShortDate } from '#lib/utils/date.svelte.js';
  import Icon from '@iconify/svelte';

  import {
    type OverlayBadgeVariant,
    overlayBadgeContainerTheme,
    overlayBadgeIconTheme,
    overlayBadgeValueTheme,
  } from '../OverlayBadge.theme';

  interface Props {
    date: number;
    variant?: OverlayBadgeVariant;
  }

  let { date, variant = 'overlay' }: Props = $props();

  const saved = $derived(new Date(date * 1000));
</script>

<div
  role="img"
  class={overlayBadgeContainerTheme({ variant })}
  aria-label={`Saved on ${formatShortDate(saved)}`}
>
  <Icon
    icon="ph:bookmark-simple-fill"
    class={overlayBadgeIconTheme({ variant })}
  />
  <span class={overlayBadgeValueTheme({ variant })}>
    <Time date={saved} format={formatShortDate} />
  </span>
</div>
