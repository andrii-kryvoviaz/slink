<script lang="ts">
  import { AccentIcon } from '@slink/feature/Share/AccentIcon';
  import { Share } from '@slink/feature/Share/State/Context';
  import type { Snippet } from 'svelte';

  import { provide } from '@slink/lib/state/use';

  import { panel } from './Panel.theme';

  interface Props {
    state: Share;
    variant?: 'card' | 'plain';
    icon?: Snippet;
    title?: Snippet;
    description?: Snippet;
    options?: Snippet;
    body: Snippet;
    footer?: Snippet;
  }

  let {
    state,
    variant = 'card',
    icon,
    title,
    description,
    options,
    body,
    footer,
  }: Props = $props();

  const hasHeader = $derived(
    Boolean(icon) || Boolean(title) || Boolean(description) || Boolean(options),
  );

  const theme = $derived(panel({ variant }));
  provide(Share, state);
</script>

<div class={theme.root()}>
  {#if hasHeader}
    <div class={theme.header()}>
      <div class={theme.titleBlock()}>
        {#if icon}
          <AccentIcon size="md">
            {@render icon()}
          </AccentIcon>
        {/if}

        {#if title || description}
          <div class={theme.textBlock()}>
            {#if title}
              <h3 class={theme.titleRow()}>
                {@render title()}
              </h3>
            {/if}
            {#if description}
              <p class={theme.description()}>
                {@render description()}
              </p>
            {/if}
          </div>
        {/if}
      </div>

      {#if options}
        <div class={theme.optionsSlot()}>
          {@render options()}
        </div>
      {/if}
    </div>
  {/if}

  <div class={theme.body()}>
    {@render body()}
  </div>

  {#if footer}
    <div class={theme.footer()}>
      {@render footer()}
    </div>
  {/if}
</div>
