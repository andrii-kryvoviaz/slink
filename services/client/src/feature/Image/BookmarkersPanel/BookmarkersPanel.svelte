<script lang="ts">
  import { AvatarStack, UserAvatar } from '@slink/feature/User';
  import Root from '@slink/feeds/core/Root.svelte';
  import Content from '@slink/feeds/core/layout/Content.svelte';
  import { ScrollArea } from '@slink/ui/components/scroll-area';
  import { StatDisclosure } from '@slink/ui/components/stat-disclosure';

  import { plural } from '#lib/utils/i18n/index.js';
  import Icon from '@iconify/svelte';

  import * as listings from '@slink/lib/state/feed/listings';
  import { formatDate } from '@slink/lib/utils/date.svelte';

  import {
    bookmarkersPanelEmptyTheme,
    bookmarkersPanelErrorTheme,
    bookmarkersPanelItemDateTheme,
    bookmarkersPanelItemNameTheme,
    bookmarkersPanelItemTheme,
    bookmarkersPanelListTheme,
    bookmarkersPanelMoreTheme,
  } from './BookmarkersPanel.theme';

  interface Props {
    imageId: string;
    count: number;
  }

  let { imageId, count }: Props = $props();

  const { feed } = listings.bookmarkers.open(
    { listing: null },
    { filter: () => imageId },
  );
  const displayCount = $derived(
    feed.ready || feed.items.length > 0 ? feed.pages.total : count,
  );
</script>

<Root {feed}>
  {#if displayCount > 0}
    <StatDisclosure
      icon="ph:bookmark-simple-fill"
      label="Bookmarked"
      value={plural(displayCount, ['By # person', 'By # people'])}
    >
      {#snippet trailing()}
        {#if feed.items.length > 0}
          <AvatarStack
            users={feed.items}
            ringClass="ring-accent-border/45 dark:ring-accent-border/14"
          />
        {/if}
      {/snippet}

      <ScrollArea maxHeight="lg" orientation="vertical" type="scroll">
        <div class={bookmarkersPanelListTheme()}>
          <Content>
            {#snippet loading()}
              <div class={bookmarkersPanelEmptyTheme()}>
                <Icon icon="svg-spinners:ring-resize" class="w-4 h-4 inline" />
              </div>
            {/snippet}
            {#snippet failure()}
              <div class={bookmarkersPanelErrorTheme()}>
                Failed to load bookmarks
                <button
                  type="button"
                  class={bookmarkersPanelMoreTheme()}
                  onclick={feed.retry}
                >
                  Retry
                </button>
              </div>
            {/snippet}
            {#snippet children()}
              {#each feed.items as bookmarker (bookmarker.id)}
                <div class={bookmarkersPanelItemTheme()}>
                  <UserAvatar
                    user={{ displayName: bookmarker.displayName }}
                    size="sm"
                  />
                  <div class="flex flex-col min-w-0 flex-1">
                    <span class={bookmarkersPanelItemNameTheme()}>
                      {bookmarker.displayName}
                    </span>
                    <span class={bookmarkersPanelItemDateTheme()}>
                      {formatDate(bookmarker.bookmarkedAt.formattedDate)}
                    </span>
                  </div>
                </div>
              {/each}
            {/snippet}
            {#snippet more()}
              <button
                type="button"
                class={bookmarkersPanelMoreTheme()}
                onclick={() => void feed.next()}
                disabled={feed.status.loading}
              >
                {#if feed.status.loading}
                  <Icon icon="svg-spinners:ring-resize" class="w-4 h-4" />
                {:else}
                  Show {feed.pages.total - feed.items.length} more
                {/if}
              </button>
            {/snippet}
          </Content>
        </div>
      </ScrollArea>
    </StatDisclosure>
  {/if}
</Root>
