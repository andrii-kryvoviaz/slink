<script lang="ts">
  import {
    actionButtonVariants,
    iconSizeVariants,
  } from '@slink/feature/Image/Actions/actions.theme';
  import { Actions } from '@slink/feature/Image/Actions/context';
  import { ButtonGroupItem } from '@slink/ui/components';

  import Icon from '@iconify/svelte';
  import type { HTMLButtonAttributes } from 'svelte/elements';

  import { use } from '@slink/lib/state';

  interface Props {
    props: HTMLButtonAttributes;
    icon: string;
    label: string;
    open: boolean;
  }

  let { props, icon, label, open }: Props = $props();
  const context = use(Actions);
</script>

<ButtonGroupItem
  {...props}
  class={actionButtonVariants({ layout: context.layout, variant: 'default' })}
  aria-label={label}
  tooltip={label}
  disableTooltip={open}
>
  <Icon {icon} class={iconSizeVariants({ layout: context.layout })} />
</ButtonGroupItem>
