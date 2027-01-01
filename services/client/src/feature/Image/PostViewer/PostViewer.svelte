<script lang="ts">
  import { trait } from '@slink/feature/Resource/traits';
  import { Button } from '@slink/ui/components/button';
  import { Dialog } from 'bits-ui';
  import { tick } from 'svelte';

  import Icon from '@iconify/svelte';

  import { use } from '@slink/lib/state';
  import { Viewer } from '@slink/lib/state/PostViewerState.svelte';
  import { messages } from '@slink/lib/utils/i18n/messages/toast.language';

  import * as gestures from '@slink/utils/ui/gestures';
  import * as keyboard from '@slink/utils/ui/keyboard';

  import PostViewerItem from './PostViewerItem.svelte';
  import PostViewerNavigation from './PostViewerNavigation.svelte';

  const viewer = use(Viewer);
  let active: HTMLElement | undefined;
  let close = $state<HTMLElement | null>(null);

  $effect(() => {
    if (viewer.isOpen && !viewer.current) void viewer.dismiss();
  });

  function change(open: boolean) {
    if (!open) void viewer.dismiss();
  }

  function focus(event: Event) {
    event.preventDefault();
    close?.focus({ preventScroll: true });
  }

  function keepOpen(event: KeyboardEvent) {
    if (document.fullscreenElement) event.preventDefault();
  }

  async function restore(event: FocusEvent) {
    const { target, relatedTarget } = event;
    if (
      relatedTarget ||
      !(target instanceof HTMLElement) ||
      !target.matches(':disabled, [inert] *')
    )
      return;

    await tick();
    if (viewer.isOpen && document.activeElement === document.body) {
      close?.focus({ preventScroll: true });
    }
  }

  function activate(node: HTMLElement) {
    active = node;
    return () => {
      if (active === node) active = undefined;
    };
  }

  function move(direction: keyboard.Direction) {
    if (document.fullscreenElement) return false;
    if (!active || active.getAnimations().length || !viewer.move(direction))
      return false;
    active = undefined;
    return true;
  }
</script>

<svelte:head>
  {#each viewer.adjacent as item (item.id)}
    {const href = $derived(trait(item).preload(item))}
    {#if href}
      <link rel="preload" as="image" {href} />
    {/if}
  {/each}
</svelte:head>

{#if viewer.failed || viewer.missing}
  <div
    class="fixed bottom-6 left-1/2 z-50 flex -translate-x-1/2 items-center gap-3 rounded-xl bg-surface p-3 shadow-lg"
  >
    {#if viewer.failed}
      <span role="alert">{messages.general.somethingWentWrong}</span>
      <Button size="sm" onclick={viewer.retryLink}>Retry</Button>
    {:else}
      <span role="alert">Media unavailable</span>
    {/if}
    <Button size="icon" aria-label="Dismiss" onclick={viewer.dismiss}>
      <Icon icon="heroicons:x-mark" class="h-4 w-4" />
    </Button>
  </div>
{/if}

<Dialog.Root
  bind:open={() => viewer.isOpen, change}
  onOpenChangeComplete={(open) => {
    if (!open) viewer.clear();
  }}
>
  {#if viewer.selected}
    <Dialog.Portal>
      <Dialog.Content
        onOpenAutoFocus={focus}
        onfocusout={restore}
        onkeydown={keyboard.arrows(move)}
        onEscapeKeydown={keepOpen}
      >
        {#snippet child({ props, open })}
          <div
            {...props}
            {@attach gestures.wheel(move)}
            {@attach gestures.swipe(move)}
            inert={!open}
            class="fixed inset-0 z-50 bg-scrim overflow-hidden motion-safe:transition-opacity motion-safe:duration-200 ease-linear motion-safe:data-starting-style:opacity-0 motion-safe:data-ending-style:opacity-0"
          >
            <Dialog.Title class="sr-only">Media viewer</Dialog.Title>
            <Dialog.Close bind:ref={close}>
              {#snippet child({ props })}
                <Button
                  {...props}
                  variant="glass-dark"
                  size="icon"
                  rounded="full"
                  motion="subtle"
                  class="absolute top-4 right-4 z-10"
                  aria-label="Close viewer"
                >
                  <Icon icon="heroicons:x-mark" class="w-5 h-5" />
                </Button>
              {/snippet}
            </Dialog.Close>

            {#if viewer.navigation}
              <PostViewerNavigation
                onPrev={() => move('prev')}
                onNext={() => move('next')}
                retry={viewer.retry}
                hasPrev={viewer.hasPrev}
                hasNext={viewer.hasNext}
                class="absolute right-4 top-1/2 -translate-y-1/2 z-10"
              />
            {/if}

            <div class="relative h-full w-full">
              {#each viewer.items as image (image.id)}
                <PostViewerItem
                  {image}
                  {activate}
                  isActive={image.id === viewer.current?.id}
                />
              {/each}
            </div>
          </div>
        {/snippet}
      </Dialog.Content>
    </Dialog.Portal>
  {/if}
</Dialog.Root>
