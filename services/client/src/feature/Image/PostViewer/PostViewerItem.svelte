<script lang="ts">
  import { ImagePlaceholder } from '@slink/feature/Image';

  import type { Attachment } from 'svelte/attachments';

  import type { MediaItem } from '@slink/lib/state/PostViewerState.svelte';

  import PostViewerSidebar from './PostViewerSidebar.svelte';

  interface Props {
    image: MediaItem;
    isActive: boolean;
    activate: Attachment<HTMLElement>;
  }

  let { image, isActive, activate }: Props = $props();
</script>

<div
  {@attach isActive ? activate : undefined}
  class="peer absolute inset-0 invisible h-dvh w-full -translate-y-full overflow-hidden aria-current:visible aria-current:translate-y-0 peer-aria-current:translate-y-full motion-safe:transition-[translate,visibility] motion-safe:duration-500 motion-safe:ease-out"
  aria-current={isActive}
  data-post-id={image.id}
  inert={!isActive}
>
  <div class="h-full w-full flex items-center justify-center p-4 lg:p-8">
    <div
      class="h-full w-full max-w-7xl flex flex-col lg:flex-row gap-4 lg:gap-8"
    >
      <div
        class="shrink-0 lg:flex-1 lg:h-full flex items-center justify-center min-w-0 overflow-hidden h-[35%] lg:max-h-none lg:min-h-0 lg:@container-[size]"
      >
        <ImagePlaceholder
          src={image.url}
          alt={image.attributes.alt}
          metadata={image.metadata}
          showMetadata={false}
          showOpenInNewTab={true}
          rounded={true}
          keepAspectRatio={false}
          objectFit="contain"
          class="shadow-2xl max-h-full max-w-full"
        />
      </div>

      <div class="flex-1 lg:w-96 lg:flex-none min-h-0 overflow-hidden">
        <PostViewerSidebar {image} {isActive} />
      </div>
    </div>
  </div>
</div>
