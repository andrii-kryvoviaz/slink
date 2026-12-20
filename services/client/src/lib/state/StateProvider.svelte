<script lang="ts" generics="Tokens extends Slices">
  import type { Snippet } from 'svelte';

  import { page } from '$app/state';

  import Root from './Root.svelte';
  import type { Input, Slices } from './scope';

  type Props = {
    slices?: Tokens;
    children: Snippet;
  } & (Record<never, never> extends Input<Tokens>
    ? { input?: Input<Tokens> }
    : { input: Input<Tokens> });

  let props: Props = $props();
</script>

{#key page.data.user?.id}
  <Root {...props} />
{/key}
