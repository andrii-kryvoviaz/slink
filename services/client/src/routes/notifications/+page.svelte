<script lang="ts">
  import { EmptyState, GhostRows } from '@slink/feature/Layout';
  import {
    NotificationActorCard,
    NotificationEntry,
    NotificationFilterBar,
    NotificationSkeleton,
    NotificationThread,
  } from '@slink/feature/Notification';
  import { Subtitle, Title } from '@slink/feature/Text';
  import * as Feed from '@slink/feeds/core';
  import { Button } from '@slink/ui/components/button';
  import * as Timeline from '@slink/ui/components/timeline';
  import { IsMounted } from 'runed';
  import { untrack } from 'svelte';

  import { goto } from '$app/navigation';
  import Icon from '@iconify/svelte';
  import { fade } from 'svelte/transition';

  import type { NotificationItem } from '@slink/api/Response';

  import { skeleton } from '@slink/lib/actions/skeleton';
  import { Notifications } from '@slink/lib/state/feed/notifications.svelte';

  import { type NotificationGroup, heading } from '@slink/utils/notification';
  import { routes } from '@slink/utils/url';

  import type { PageProps } from './$types';

  const timing = { skeleton: 30 } as const;
  let { data }: PageProps = $props();
  const mounted = new IsMounted();

  const notifications = new Notifications(data);
  const { feed, unread } = notifications;

  $effect(() => {
    const initial = data.listing;
    untrack(() => {
      if (initial?.data.length && !notifications.isFiltered)
        void unread.refresh();
    });
  });

  function open(target: NotificationGroup | NotificationItem) {
    const rows = 'items' in target ? target.items : [target];
    const [latest] = rows;
    if (!latest) return;
    void notifications.mark(rows);
    void goto(
      routes.general.explorePost(
        latest.reference.id,
        latest.relatedComment?.id,
      ),
    );
  }

  const pagingUnread = $derived(
    notifications.activeFilter === 'unread' && feed.status.loading,
  );
</script>

<svelte:head>
  <title>Notifications | Slink</title>
</svelte:head>

<Feed.Root {feed}>
  <section>
    <div
      class="flex flex-col px-4 py-6 sm:px-6 w-full max-w-xl"
      {@attach skeleton(feed, { showDelay: timing.skeleton })}
    >
      <header class="mb-8" in:fade={{ duration: 300 }}>
        <div class="flex items-start justify-between gap-4">
          <div>
            <Title>Notifications</Title>
            <Subtitle class="min-h-[1lh]">
              {#if unread.count > 0}
                {unread.count} unread
              {/if}
            </Subtitle>
          </div>

          {#if unread.count > 0}
            <Button
              variant="glass"
              size="sm"
              rounded="full"
              disabled={pagingUnread}
              onclick={() => notifications.markAllAsRead()}
            >
              <Icon icon="ph:checks" class="w-4 h-4" />
              Mark all read
            </Button>
          {/if}
        </div>
      </header>

      {#if notifications.isFiltered || !feed.isEmpty}
        <NotificationFilterBar
          value={notifications.activeFilter}
          onChange={(id) => notifications.applyFilter(id)}
        />
      {/if}

      <Feed.Content>
        {#snippet loading()}
          <div in:fade={{ duration: 200 }}>
            <NotificationSkeleton count={12} />
          </div>
        {/snippet}
        {#snippet empty()}
          {#if notifications.isFiltered}
            <div in:fade={{ duration: 200 }}>
              <EmptyState
                kind="first-use"
                title="Nothing here"
                description="No notifications match this filter."
              >
                {#snippet preview()}
                  <GhostRows />
                {/snippet}
              </EmptyState>
            </div>
          {:else}
            <div in:fade={{ duration: 200 }}>
              <EmptyState
                kind="first-use"
                title="All caught up"
                description="Activity on your images will show up here."
              >
                {#snippet preview()}
                  <GhostRows />
                {/snippet}
              </EmptyState>
            </div>
          {/if}
        {/snippet}
        {#snippet more()}
          <Feed.More class="mt-6" />
        {/snippet}
        <div inert={feed.replacing || pagingUnread} in:fade={{ duration: 400 }}>
          <Timeline.Root class="gap-0">
            {#each notifications.timeline as { group, day }, index (group.key)}
              {#snippet label()}
                <span>
                  {mounted.current && day ? heading(day) : '\u00a0'}
                </span>
              {/snippet}
              {@const show = mounted.current ? Boolean(day) : index === 0}
              <Timeline.Group
                label={show ? label : undefined}
                class="not-first:data-[label=true]:mt-7"
              >
                <NotificationEntry
                  {group}
                  onOpen={open}
                  onMarkRead={(group) => notifications.mark(group.items)}
                >
                  {#if group.type === 'comment' || group.type === 'comment_reply'}
                    <NotificationThread {group} onOpenItem={open} />
                  {:else if group.type === 'added_to_bookmarks'}
                    <NotificationActorCard {group} />
                  {/if}
                </NotificationEntry>
              </Timeline.Group>
            {/each}
          </Timeline.Root>
        </div>
      </Feed.Content>
    </div>
  </section>
</Feed.Root>
