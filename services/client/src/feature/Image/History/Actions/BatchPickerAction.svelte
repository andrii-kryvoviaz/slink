<script lang="ts" generics="Item extends { id: string }">
  import { BatchActionConfirmation } from '@slink/feature/Image';
  import { Button } from '@slink/ui/components/button';
  import type {
    PickerCreate,
    SelectionState,
  } from '@slink/ui/components/picker';
  import { Overlay } from '@slink/ui/components/popover';
  import type { Snippet } from 'svelte';

  import Icon from '@iconify/svelte';

  import type { BatchPickerState } from '../BatchPickerState.svelte';

  interface List {
    isLoading: boolean;
    showSearch: boolean;
    getItemState: (id: string) => SelectionState;
    onToggle: (item: Item) => void;
    create: PickerCreate;
    onSearch: (term: string) => void;
  }

  interface Props {
    icon: string;
    label: string;
    confirmLabel: string;
    selectedCount: number;
    loading?: boolean;
    state: BatchPickerState<Item>;
    children: Snippet<[Item[], List]>;
  }

  let {
    icon,
    label,
    confirmLabel,
    selectedCount,
    loading = false,
    state,
    children,
  }: Props = $props();

  const list = $derived<List>({
    isLoading: state.picker.isLoading,
    showSearch: true,
    getItemState: (id) => state.selection.getState(id),
    onToggle: (item) => state.selection.toggle(item.id),
    create: { detailed: state.create },
    onSearch: (term) => state.picker.search(term),
  });

  const close = () => (state.open = false);
  const apply = () => {
    void state.apply();
    close();
  };
</script>

<Overlay
  bind:open={() => state.open, state.change}
  variant="floating"
  rounded="xl"
  contentProps={{ align: 'center', side: 'top', sideOffset: 8 }}
>
  {#snippet trigger()}
    <Button
      variant="ghost"
      size="sm"
      rounded="full"
      class="gap-1.5"
      disabled={loading}
    >
      <Icon {icon} class="w-4 h-4" />
      <span class="hidden sm:inline">{label}</span>
    </Button>
  {/snippet}
  <BatchActionConfirmation
    count={selectedCount}
    {icon}
    {loading}
    onCancel={close}
  >
    {#snippet title()}{confirmLabel}{/snippet}
    {#snippet description()}Select items to apply{/snippet}
    <div class="[&>*]:w-full">
      {@render children(state.picker.items, list)}
    </div>
    {#snippet actions()}
      <Button
        variant="glass"
        rounded="full"
        size="sm"
        onclick={close}
        class="flex-1"
        disabled={loading}
      >
        Cancel
      </Button>
      <Button
        variant="default"
        rounded="full"
        size="sm"
        onclick={apply}
        class="flex-1 gap-1.5 font-medium shadow-lg hover:shadow-xl transition-all duration-200"
        disabled={!state.selection.hasChanges || loading}
      >
        <Icon icon="lucide:check" class="h-4 w-4" />
        Apply
      </Button>
    {/snippet}
  </BatchActionConfirmation>
</Overlay>
