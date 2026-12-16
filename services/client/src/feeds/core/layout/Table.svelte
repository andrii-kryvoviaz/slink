<script lang="ts" generics="T extends object">
  import { Listing } from '@slink/feeds/core/context';
  import {
    ColumnToggle,
    type DataTableFeatures,
    useDataTable,
  } from '@slink/ui/components/data-table';
  import type { ColumnDef, SortingState, Table } from '@tanstack/table-core';
  import { type Snippet, onDestroy } from 'svelte';

  import type { ViewMode } from '@slink/lib/settings';
  import { use } from '@slink/lib/state/use';

  import * as layout from './state.svelte';

  interface Props {
    is: ViewMode;
    columns: ColumnDef<DataTableFeatures, T>[];
    sorting?: SortingState;
    onSort?: (orderBy: string | null, order: 'asc' | 'desc') => void;
    children: Snippet<[Table<DataTableFeatures, T>]>;
  }

  let { is, columns, sorting, onSort, children }: Props = $props();

  const scope = use(Listing);
  const table = useDataTable<T>({
    get columns() {
      return columns;
    },
    get initialSorting() {
      return sorting;
    },
    onSortingChange: (orderBy, order) => onSort?.(orderBy, order),
    data: () => scope.feed.items as T[],
    getRowId: (row) => scope.feed.id(row),
    get tableSettings() {
      return scope.table;
    },
  });

  onDestroy(
    use(layout.Layout).register({
      get is() {
        return is;
      },
      pageSize: true,
      body,
      columns: toggle,
    }),
  );
</script>

{#snippet body()}
  {@render children(table)}
{/snippet}

{#snippet toggle()}
  <ColumnToggle {table} />
{/snippet}
