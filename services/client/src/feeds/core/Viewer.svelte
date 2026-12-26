<script lang="ts">
  import { ApiClient } from '@slink/api';
  import { type Snippet, untrack } from 'svelte';

  import type { ResourceItem, UnavailableItem } from '@slink/api/Response';
  import { hasMedia } from '@slink/api/Response/Resource/ResourceResponse';

  import { use } from '@slink/lib/state';
  import { Viewer } from '@slink/lib/state/PostViewerState.svelte';
  import { current } from '@slink/lib/state/core/url.svelte';
  import { Link } from '@slink/lib/state/viewer/Link';

  import Root from './Root.svelte';
  import type { Scope } from './context';

  interface Props {
    feed: Omit<Scope['feed'], 'items'> & {
      readonly items: { resource?: ResourceItem | UnavailableItem }[];
    };
    read?: (id: string) => Promise<ResourceItem>;
    unavailable?: boolean;
    children: Snippet;
  }

  let {
    feed,
    read = (id) => ApiClient.image.getMedia(id),
    unavailable,
    children,
  }: Props = $props();

  const items = $derived(
    feed.items.flatMap(({ resource }) => resource ?? []).filter(hasMedia),
  );

  const link = new Link();
  const state = use(Viewer, {
    get media() {
      return items;
    },
    get feed() {
      return feed;
    },
    read: (id) => read(id),
    link,
  });

  $effect(() => {
    if (unavailable) return untrack(() => void state.dismiss());
    if (state.isOpen) return;
    const requested = current().searchParams.get('post');
    const ready = feed.ready;
    untrack(() => {
      if (!link.pending) void state.restore(requested, ready);
    });
  });
</script>

<Root {feed}>
  {@render children()}
</Root>
