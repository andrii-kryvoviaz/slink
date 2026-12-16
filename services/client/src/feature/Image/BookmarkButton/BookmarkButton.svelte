<script lang="ts">
  import * as Toolbar from '@slink/ui/components/toolbar';
  import { Tooltip, type TooltipVariant } from '@slink/ui/components/tooltip';
  import { mergeProps } from 'bits-ui';

  import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
  import { page } from '$app/state';
  import Icon from '@iconify/svelte';

  import { Bookmarks } from '@slink/lib/state/bookmarks.svelte';
  import { Images } from '@slink/lib/state/entity';
  import { use } from '@slink/lib/state/use';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  import {
    type BookmarkButtonSize,
    type BookmarkButtonVariant,
    bookmarkButtonTheme,
    bookmarkCountTheme,
    bookmarkIconTheme,
    bookmarkTriggerTheme,
  } from './BookmarkButton.theme';

  interface Props {
    imageId: string;
    imageOwnerId: string;
    isBookmarked?: boolean;
    bookmarkCount?: number;
    size?: BookmarkButtonSize;
    variant?: BookmarkButtonVariant;
    showCount?: boolean;
    tooltipVariant?: TooltipVariant;
  }

  let {
    imageId,
    imageOwnerId,
    isBookmarked = false,
    bookmarkCount = 0,
    size = 'md',
    variant = 'default',
    showCount = true,
    tooltipVariant = 'subtle',
  }: Props = $props();

  const model = use(Bookmarks);
  const item = use(Images).item(() => imageId);
  const base = $derived(
    item.ready ? item.value : { isBookmarked, bookmarkCount },
  );
  const status = $derived(model.view(imageId, base));
  const active = $derived(status.isBookmarked);
  const count = $derived(status.bookmarkCount ?? 0);
  const isLoading = $derived(status.pending);

  const currentUser = $derived(page.data.user ?? null);
  const isOwnImage = $derived(currentUser?.id === imageOwnerId);
  const isAuthenticated = $derived(!!currentUser);

  const handleClick = async (e: MouseEvent) => {
    e.stopPropagation();
    e.preventDefault();

    if (isLoading) return;

    if (!isAuthenticated) {
      toast.info(messages.bookmark.signInRequired);
      return;
    }

    if (isOwnImage) {
      toast.info(messages.bookmark.cantBookmarkOwn);
      return;
    }

    const id = imageId;
    const value = !active;

    try {
      const changed = await model.set({ id, value, base: status });
      if (changed && value) toast.success(messages.bookmark.added);
    } catch {
      toast.error(messages.bookmark.failedToUpdate);
    }
  };

  const tooltipText = $derived(
    isOwnImage
      ? "Can't bookmark own image"
      : active
        ? 'Remove bookmark'
        : 'Save',
  );
</script>

{#snippet content()}
  <span class="relative flex items-center justify-center">
    {#if active}
      <Icon
        icon="ph:bookmark-simple-fill"
        class={bookmarkIconTheme({
          size,
          variant,
          active: true,
          loading: isLoading,
        })}
      />
    {:else}
      <Icon
        icon="ph:bookmark-simple"
        class={bookmarkIconTheme({
          size,
          variant,
          active: false,
          loading: isLoading,
        })}
      />
    {/if}
  </span>
  {#if showCount && count > 0}
    <span class={bookmarkCountTheme({ size, variant, active })}>
      {count}
    </span>
  {/if}
{/snippet}

{#if variant === 'toolbar' || variant === 'overlay'}
  <Tooltip side="top" sideOffset={6} variant={tooltipVariant}>
    {#snippet triggerChild({ props })}
      <Toolbar.Button
        {...mergeProps(props, { onclick: handleClick })}
        class={bookmarkTriggerTheme({ size, variant })}
        loading={isLoading}
        disabled={isLoading}
        aria-label={tooltipText}
        aria-pressed={active}
      >
        {@render content()}
      </Toolbar.Button>
    {/snippet}
    {tooltipText}
  </Tooltip>
{:else}
  <Tooltip side="top" sideOffset={6} variant={tooltipVariant}>
    {#snippet trigger()}
      <button
        class={bookmarkButtonTheme({
          size,
          variant,
          active,
          loading: isLoading,
        })}
        onclick={handleClick}
        disabled={isLoading}
        aria-label={tooltipText}
        aria-pressed={active}
      >
        {@render content()}
      </button>
    {/snippet}
    {tooltipText}
  </Tooltip>
{/if}
