<script lang="ts">
  import { ButtonGroupItem } from '@slink/ui/components';

  import { routes } from '#lib/utils/url/routes/index.js';
  import Icon from '@iconify/svelte';

  import { cn } from '@slink/utils/ui';

  import { iconSizeVariants, shareCapsuleVariants } from '../actions.theme';
  import { getImageActionsContext } from '../context';

  const context = getImageActionsContext();
  const capsule = $derived(shareCapsuleVariants({ layout: context.layout }));
</script>

<ButtonGroupItem
  variant="primary"
  href={routes.image.view(context.image.fileName)}
  download={context.image.fileName}
  class={capsule.download()}
  onclick={context.actions.download}
  aria-label="Download image"
  tooltip={context.showLabels ? undefined : 'Download'}
>
  <Icon
    icon="lucide:download"
    class={cn(
      iconSizeVariants({ layout: context.layout }),
      capsule.downloadIcon(),
    )}
  />
  {#if context.showLabels}
    <span class={capsule.label()}>Download</span>
  {/if}
</ButtonGroupItem>
