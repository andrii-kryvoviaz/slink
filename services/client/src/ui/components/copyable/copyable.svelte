<script lang="ts">
  import type { Snippet } from 'svelte';

  import { copyText } from '#lib/utils/ui/clipboard.js';

  import { use } from '@slink/lib/state';
  import { Copy } from '@slink/lib/state/core/copy.svelte';

  interface CopyState {
    copied: boolean;
    copy: () => Promise<void>;
  }

  interface Props {
    text: string | (() => Promise<string | void>);
    delay?: number;
    children: Snippet<[CopyState]>;
  }

  let { text, delay = 1500, children }: Props = $props();

  const state = use(Copy<void>, {
    write: async () => {
      let resolved: string | void;
      if (typeof text === 'string') {
        resolved = text;
      } else {
        resolved = await text().catch(() => undefined);
      }
      if (!resolved) return false;
      return copyText(resolved);
    },
    get delay() {
      return delay;
    },
  });
</script>

{@render children({ copied: state.copied, copy: state.copy })}
