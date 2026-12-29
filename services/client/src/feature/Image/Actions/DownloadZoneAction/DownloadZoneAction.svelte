<script lang="ts">
  import {
    iconSizeVariants,
    shareCapsuleVariants,
  } from '@slink/feature/Image/Actions/actions.theme';
  import { Actions } from '@slink/feature/Image/Actions/context';
  import { ButtonGroupItem } from '@slink/ui/components';

  import { routes } from '#lib/utils/url/routes/index.js';
  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';

  import { cn } from '@slink/utils/ui';

  const context = use(Actions);
  const capsule = $derived(shareCapsuleVariants({ layout: context.layout }));
</script>

<ButtonGroupItem
  variant="primary"
  href={routes.image.view(context.image.media.fileName)}
  download={context.image.media.fileName}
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
