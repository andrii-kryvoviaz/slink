<script
  lang="ts"
  generics="TData extends import('@tanstack/table-core').RowData"
>
  import { Button } from '@slink/ui/components/button';
  import type { DataTableFeatures } from '@slink/ui/components/data-table';
  import { Select } from '@slink/ui/components/select';
  import type { Table as TanstackTable } from '@tanstack/table-core';

  import Icon from '@iconify/svelte';

  interface Props {
    table: TanstackTable<DataTableFeatures, TData>;
  }

  let { table }: Props = $props();

  const hidableColumns = $derived(
    table.getAllColumns().filter((col) => col.getCanHide()),
  );

  const columnItems = $derived(
    hidableColumns.map((col) => {
      const { header, meta } = col.columnDef;
      return {
        value: col.id,
        label: meta?.label ?? (typeof header === 'string' ? header : col.id),
      };
    }),
  );

  const visibleColumnIds = $derived(
    hidableColumns.filter((col) => col.getIsVisible()).map((col) => col.id),
  );

  const handleChange = (values: string[]) => {
    const selected = new Set(values);
    table.setColumnVisibility((current) => {
      const next = { ...current };
      for (const column of hidableColumns) {
        next[column.id] = selected.has(column.id);
      }
      return next;
    });
  };
</script>

<Select
  type="multiple"
  items={columnItems}
  value={visibleColumnIds}
  onValueChange={handleChange}
  itemClass="capitalize"
  align="end"
>
  {#snippet trigger(props)}
    <Button
      {...props}
      variant="glass"
      size="sm"
      rounded="lg"
      class="gap-2 w-full sm:w-auto"
    >
      <Icon icon="heroicons:adjustments-horizontal" class="size-4" />
      Columns
      <Icon icon="heroicons:chevron-down" class="size-4" />
    </Button>
  {/snippet}
</Select>
