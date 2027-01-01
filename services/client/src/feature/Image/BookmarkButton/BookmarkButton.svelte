<script lang="ts">
  import * as Toolbar from '@slink/ui/components/toolbar';
  import { Tooltip, type TooltipVariant } from '@slink/ui/components/tooltip';
  import { mergeProps } from 'bits-ui';

  import { toast } from '#lib/utils/ui/toast-sonner.svelte.js';
  import Icon from '@iconify/svelte';

  import type { MediaItem } from '@slink/api/Response';

  import { account } from '@slink/lib/auth/account.svelte';
  import { use } from '@slink/lib/state';
  import { Bookmarks } from '@slink/lib/state/bookmarks.svelte';
  import { Images } from '@slink/lib/state/entity';
  import { Query } from '@slink/lib/state/entity/query';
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
    image: MediaItem;
    size?: BookmarkButtonSize;
    variant?: BookmarkButtonVariant;
    showCount?: boolean;
    tooltipVariant?: TooltipVariant;
  }

  let {
    image,
    size = 'md',
    variant = 'default',
    showCount = true,
    tooltipVariant = 'subtle',
  }: Props = $props();

  const model = use(Bookmarks);
  new Query(use(Images).store, () => image.id);
  const status = $derived(model.view(image.id, image));
  const active = $derived(status.isBookmarked);
  const count = $derived(status.bookmarkCount ?? 0);
  const isLoading = $derived(status.pending);

  const isOwnImage = $derived(account.is(image.owner.id));

  const handleClick = (e: MouseEvent) => {
    e.stopPropagation();
    e.preventDefault();

    if (!account.signed) {
      toast.info(messages.bookmark.signInRequired);
      return;
    }

    if (isOwnImage) {
      toast.info(messages.bookmark.cantBookmarkOwn);
      return;
    }

    void model.set({ id: image.id, value: !active, base: status });
  };

  const tooltipText = $derived(
    isOwnImage
      ? "Can't bookmark own media"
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
