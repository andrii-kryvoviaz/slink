<script lang="ts">
  import { traits } from '@slink/feature/Resource/traits';
  import { ShortLink } from '@slink/feature/Share/ShortLink';
  import { Posters } from '@slink/feature/Video';
  import { LazyImage } from '@slink/ui/components/lazy-image';

  import Icon from '@iconify/svelte';

  import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

  import { use } from '@slink/lib/state';

  import { PreviewUrl, routes } from '@slink/utils/url';

  import { shareableCell } from '../SharesDataTable.theme';

  interface Props {
    share: ShareListItemResponse;
    size?: 'sm' | 'md';
  }

  let { share, size = 'md' }: Props = $props();

  const theme = $derived(shareableCell({ size }));

  const preview = use(Posters).wait(() => ({
    id: share.shareable.id,
    src: PreviewUrl.shareable(share, { width: 96, height: 96 }),
    state: share.shareable.poster,
  }));

  const href = $derived.by<string>(() => {
    if (share.type === 'collection') {
      return routes.collection.detail(share.shareable.id);
    }

    return routes.media.info(share.shareable.id);
  });
</script>

<div class={theme.root()}>
  <a {href} class={theme.thumbWrap()} tabindex="-1" aria-hidden="true">
    <div class={theme.thumb()}>
      <LazyImage
        src={preview.src}
        alt={share.shareable.name}
        class="w-full h-full object-cover"
        containerClass="w-full h-full"
      >
        {#snippet placeholder()}
          <Icon icon={traits[share.type].icon} class={theme.thumbIcon()} />
        {/snippet}
      </LazyImage>
    </div>
    {#if share.type === 'collection'}
      <span class={theme.corner()}>
        <Icon icon="ph:folder-simple" class={theme.cornerIcon()} />
      </span>
    {/if}
  </a>
  <div class={theme.text()}>
    <a {href} class={theme.name()} title={share.shareable.name}>
      {share.shareable.name}
    </a>
    <ShortLink url={share.shareUrl} />
  </div>
</div>
