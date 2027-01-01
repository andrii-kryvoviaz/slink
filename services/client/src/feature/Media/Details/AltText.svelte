<script lang="ts">
  import { EditableText } from '@slink/feature/Text';
  import * as Popover from '@slink/ui/components/popover';
  import { PopoverContentTheme } from '@slink/ui/components/popover/themes';

  import Icon from '@iconify/svelte';

  import type { MediaItem } from '@slink/api/Response';

  import { use } from '@slink/lib/state';
  import { Library } from '@slink/lib/state/entity';

  import { cn } from '@slink/utils/ui/index.js';

  let { item }: { item: MediaItem } = $props();

  const media = use(Library).item(() => item.id);
</script>

<EditableText
  value={item.media.alt}
  type="input"
  placeholder="Add alt text..."
  emptyText="Click to add alt text..."
  isLoading={media.alt.pending}
  on={{ change: media.alt }}
>
  {#snippet header({ isLoading })}
    <div class="flex items-center gap-2 mb-1.5">
      <span class="text-lg font-semibold text-foreground">Alt text</span>
      <Popover.Root>
        <Popover.Trigger
          aria-label="What is alt text?"
          class="inline-flex items-center justify-center w-3.5 h-3.5 rounded text-foreground-subtle hover:text-foreground-soft outline-none focus-visible:text-foreground-soft focus-visible:ring-2 focus-visible:ring-ring/50 transition-colors duration-150"
        >
          <Icon icon="lucide:info" class="w-3.5 h-3.5" />
        </Popover.Trigger>
        <Popover.Content
          side="bottom"
          align="start"
          sideOffset={8}
          class={cn(
            PopoverContentTheme({
              variant: 'glass',
              size: 'sm',
              rounded: 'xl',
            }),
            'w-80',
          )}
        >
          <div class="space-y-1.5">
            <h4 class="text-sm font-semibold text-foreground">
              What is alt text?
            </h4>
            <p class="text-xs text-foreground-muted">
              Alt text is a short written description of an image. Screen
              readers read it aloud to people who can't see the image, and
              browsers show it when the image fails to load.
            </p>
            <p class="text-xs text-foreground-muted">
              For good alt text: describe what the image shows in a sentence or
              two, starting with the most important detail. Include any
              important text that appears in the image, and skip “image of” or
              “picture of”, because screen readers already announce that it's an
              image.
            </p>
          </div>
        </Popover.Content>
      </Popover.Root>
      {#if isLoading}
        <Icon
          icon="lucide:loader-2"
          class="h-3.5 w-3.5 text-foreground-muted animate-spin"
        />
      {/if}
    </div>
  {/snippet}
</EditableText>
