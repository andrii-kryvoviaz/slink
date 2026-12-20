import {
  type ColumnDef,
  type ColumnVisibilityState,
  type RowData,
  type SortingState,
  columnVisibilityFeature,
  createTable,
  functionalUpdate,
  metaHelper,
  rowSortingFeature,
  tableFeatures,
} from '@tanstack/svelte-table';

import type { Table } from '@slink/lib/state/core/feed/Feed.svelte';

interface DataTableColumnMeta {
  className?: string;
  label?: string;
}

const features = tableFeatures({
  rowSortingFeature,
  columnVisibilityFeature,
  columnMeta: metaHelper<DataTableColumnMeta>(),
});

export type DataTableFeatures = typeof features;

interface UseDataTableOptions<TData extends RowData> {
  data: () => TData[];
  columns: ColumnDef<DataTableFeatures, TData>[];
  initialSorting?: SortingState;
  getRowId: (row: TData) => string;
  onSortingChange?: (orderBy: string | null, order: 'asc' | 'desc') => void;
  tableSettings?: Table;
}

export function useDataTable<TData extends RowData>(
  options: UseDataTableOptions<TData>,
) {
  let sorting = $state.raw<SortingState>(options.initialSorting ?? []);
  let local = $state.raw<ColumnVisibilityState>({});
  const visibility = $derived(options.tableSettings?.columnVisibility ?? local);

  return createTable({
    features,
    get data() {
      return options.data();
    },
    columns: options.columns,
    getRowId: options.getRowId,
    state: {
      get sorting() {
        return sorting;
      },
      get columnVisibility() {
        return visibility;
      },
    },
    manualSorting: true,
    onSortingChange(updater) {
      sorting = functionalUpdate(updater, sorting);
      const first = sorting[0];
      options.onSortingChange?.(
        first?.id ?? null,
        first?.desc ? 'desc' : 'asc',
      );
    },
    onColumnVisibilityChange(updater) {
      const next = functionalUpdate(updater, visibility);
      if (options.tableSettings) {
        options.tableSettings.columnVisibility = next;
      } else {
        local = next;
      }
    },
  });
}
