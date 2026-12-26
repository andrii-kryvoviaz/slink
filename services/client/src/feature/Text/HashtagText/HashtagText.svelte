<script lang="ts">
  import { createHashtagSearchUrl } from '#lib/utils/text/hashtag.js';
  import { className } from '#lib/utils/ui/className.js';
  import { goto } from '$app/navigation';

  import { Key } from '@slink/utils/ui';

  import { type HashtagVariant, hashtagVariants } from './HashtagText.theme';

  const HASHTAG = /(#\w+)/;
  const EMPHASIS =
    /(\*\*(?!\*\*).+?\*\*(?!\*)|\*(?:\*\*[^*\n]+\*\*|[^*\n])+\*(?!\*))/;

  interface Props extends HashtagVariant {
    text: string;
    interactive?: boolean;
    class?: string;
    onBeforeNavigate?: () => void;
  }

  let {
    text,
    interactive = true,
    class: classNameProp = '',
    variant = 'secondary',
    size = 'md',
    rounded = 'md',
    onBeforeNavigate,
    ...props
  }: Props = $props();

  const parts = $derived(text?.split(HASHTAG) ?? []);
  const hashtagClasses = $derived(hashtagVariants({ variant, size, rounded }));

  const handleHashtagClick = (hashtag: string): void => {
    onBeforeNavigate?.();
    goto(createHashtagSearchUrl(hashtag));
  };

  const handleKeyDown = (event: KeyboardEvent, hashtag: string): void => {
    if (event.key === Key.Enter || event.key === Key.Space) {
      event.preventDefault();
      handleHashtagClick(hashtag);
    }
  };
</script>

{#snippet formatted(value: string)}
  {#each value.split(EMPHASIS) as part, index}
    {#if index % 2 === 0}
      {part}
    {:else if part.startsWith('**')}
      <strong>{@render formatted(part.slice(2, -2))}</strong>
    {:else}
      <em>{@render formatted(part.slice(1, -1))}</em>
    {/if}
  {/each}
{/snippet}

<span class={classNameProp}>
  {#each parts as part, index}
    {#if index % 2 === 0}
      {@render formatted(part)}
    {:else if interactive}
      <span
        class={className(hashtagClasses)}
        data-hashtag={part.slice(1)}
        title="Click to search for {part}"
        role="button"
        tabindex="0"
        onclick={(e) => {
          e.stopPropagation();
          handleHashtagClick(part.slice(1));
        }}
        onkeydown={(event) => handleKeyDown(event, part.slice(1))}
        {...props}
      >
        {part}
      </span>
    {:else}
      {part}
    {/if}
  {/each}
</span>
