<script lang="ts">
  import { KeyboardKey } from '@slink/feature/Text';
  import type { KeyboardKeyProps } from '@slink/feature/Text';

  import { page } from '$app/state';

  import { useUserAgent } from '@slink/utils/http/useUserAgent.svelte';
  import { blocked } from '@slink/utils/ui/keyboard';

  interface Props extends KeyboardKeyProps {
    class?: string;
    control?: boolean;
    alt?: boolean;
    shift?: boolean;
    key: string;
    onHit?: () => boolean | void | Promise<void>;
    enabled?: boolean;
    hidden?: boolean;
  }

  let {
    control = false,
    alt = false,
    shift = false,
    key = '',
    onHit = undefined,
    enabled = true,
    hidden = false,
    ...props
  }: Props = $props();

  const userAgent = useUserAgent(page.data.userAgent);

  function handle(event: KeyboardEvent) {
    if (!enabled || !onHit || blocked(event)) return;
    if (event.altKey !== alt || event.shiftKey !== shift) return;
    const pressed = userAgent.isApple ? event.metaKey : event.ctrlKey;
    if (control ? !pressed : event.metaKey || event.ctrlKey) return;

    const value = key.toLowerCase();
    if (event.key.toLowerCase() !== value && event.code.toLowerCase() !== value)
      return;
    if (onHit() !== false) event.preventDefault();
  }
</script>

<svelte:window onkeydown={handle} />

{#if !hidden}
  <div class="flex items-center gap-2 justify-center">
    {#if control}
      <KeyboardKey {...props}>
        {#if userAgent.isApple}
          ⌘ cmd
        {:else}
          Ctrl
        {/if}
      </KeyboardKey>
      <span>+</span>
    {/if}
    {#if alt}
      <KeyboardKey {...props}>Alt</KeyboardKey>
      <span>+</span>
    {/if}
    {#if shift}
      <KeyboardKey {...props}>Shift</KeyboardKey>
      <span>+</span>
    {/if}
    <KeyboardKey {...props}>
      {key}
    </KeyboardKey>
  </div>
{/if}
