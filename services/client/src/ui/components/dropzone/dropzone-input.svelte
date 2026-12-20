<script lang="ts">
  import type { HTMLInputAttributes } from 'svelte/elements';

  import { use } from '@slink/lib/state';

  import { Key, cn } from '@slink/utils/ui/index.js';

  import { Dropzone } from './context.svelte.js';
  import { dropzoneInputTheme } from './dropzone.theme';

  interface Props extends HTMLInputAttributes {
    class?: string;
  }

  let { class: className, children, ...restProps }: Props = $props();

  const current = use(Dropzone);

  let input: HTMLInputElement | undefined = $state();

  function keydown(ev: KeyboardEvent) {
    if (ev.target !== ev.currentTarget) return;
    if (ev.key !== Key.Space && ev.key !== Key.Enter) return;

    ev.preventDefault();
    input?.click();
  }

  function onClick() {
    input?.click();
  }
</script>

<div
  data-slot="dropzone-input"
  class={cn(dropzoneInputTheme(), className)}
  role="button"
  tabindex={current.disabled ? -1 : 0}
  aria-disabled={current.disabled}
  onkeydown={keydown}
  onclick={onClick}
>
  {@render children?.()}
</div>
<label class="hidden">
  <input
    {...restProps}
    bind:this={input}
    onchange={current.handleFileInput}
    multiple={current.multiple}
    disabled={current.disabled}
    class="absolute inset-0 block h-full w-full cursor-pointer opacity-0"
    type="file"
  />
</label>
