<script lang="ts" generics="T extends object">
  import { type Snippet, untrack } from 'svelte';

  import { use } from '@slink/lib/state';
  import {
    type MediaItem,
    Viewer,
  } from '@slink/lib/state/PostViewerState.svelte';
  import { current } from '@slink/lib/state/core/url.svelte';
  import { Link } from '@slink/lib/state/viewer/Link';

  import Root from './Root.svelte';
  import type { Scope } from './context';

  interface Props {
    feed: Omit<Scope['feed'], 'items'> & { readonly items: T[] };
    media: (row: T) => MediaItem | null | undefined;
    unavailable?: boolean;
    children: Snippet;
  }

  let { feed, media, unavailable, children }: Props = $props();

  const items = $derived(feed.items.flatMap((row) => media(row) ?? []));

  const link = new Link();
  const state = use(Viewer, {
    get media() {
      return items;
    },
    get feed() {
      return feed;
    },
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
