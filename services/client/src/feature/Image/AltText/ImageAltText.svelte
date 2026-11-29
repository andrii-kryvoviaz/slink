<script lang="ts">
  import { EditableText } from '@slink/feature/Text';

  import Icon from '@iconify/svelte';

  interface Props {
    alt: string;
    isLoading?: boolean;
    on?: {
      change: (alt: string) => void;
    };
  }

  let { alt, isLoading = false, on }: Props = $props();
</script>

<EditableText
  value={alt}
  type="input"
  placeholder="Add alt text..."
  emptyText="Click to add alt text..."
  {isLoading}
  on={{ change: on?.change }}
>
  {#snippet header({ isLoading })}
    <div class="flex items-center gap-2 mb-1.5">
      <span class="text-lg font-semibold text-foreground">Alt text</span>
      {#if isLoading}
        <Icon
          icon="lucide:loader-2"
          class="h-3.5 w-3.5 text-foreground-muted animate-spin"
        />
      {/if}
    </div>
  {/snippet}
</EditableText>
