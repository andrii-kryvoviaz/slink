<script lang="ts">
  import { DropdownSimple } from '@slink/ui/components/dropdown-simple';
  import type { Snippet } from 'svelte';

  import type { Attachment } from 'svelte/attachments';

  import { use } from '@slink/lib/state';

  import Icon from '../icon.svelte';
  import Item from '../item.svelte';
  import { Panels } from '../panels.svelte';
  import Content from './content.svelte';

  interface Props {
    label: string;
    anchor?: HTMLElement;
    children: Snippet;
  }

  let { label, anchor, children }: Props = $props();

  const panels = use(Panels);

  let open = $state(false);
  let opener = $state.raw<HTMLElement | null>(null);

  const mark: Attachment<HTMLElement> = (node) => {
    opener = node;
    return () => {
      if (opener === node) opener = null;
    };
  };

  const show = (next: boolean) => {
    if (next) panels.close();
    open = next;
  };
</script>

<DropdownSimple bind:open={() => open, show}>
  {#snippet trigger(props)}
    <Item {...props} {label} {@attach mark}>
      <Icon name="lucide:ellipsis" />
    </Item>
  {/snippet}
  <Content place={{ opener, anchor: anchor ?? opener }}>
    {@render children()}
  </Content>
</DropdownSimple>
