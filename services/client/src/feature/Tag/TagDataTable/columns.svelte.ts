import { TagActionsCell, TagCountCell, TagNameCell } from '@slink/feature/Tag';
import {
  type DataTableFeatures,
  SortableHeader,
  renderComponent,
} from '@slink/ui/components/data-table';
import type { ColumnDef } from '@tanstack/table-core';

import type { Tag } from '@slink/api/Resources/TagResource';

export function createTagColumns(): ColumnDef<DataTableFeatures, Tag>[] {
  return [
    {
      accessorKey: 'name',
      enableSorting: true,
      header: ({ column }) =>
        renderComponent(SortableHeader, { label: 'Name', column }),
      meta: {
        className: 'sm:w-[300px]',
        label: 'Name',
      },
      cell: ({ row }) => {
        const tag = row.original;
        return renderComponent(TagNameCell, { tag });
      },
    },
    {
      accessorKey: 'resourceCount',
      enableSorting: false,
      header: 'Images',
      meta: {
        className: 'text-center',
      },
      cell: ({ row }) => {
        const tag = row.original;
        return renderComponent(TagCountCell, {
          count: tag.resourceCount,
          type: 'images',
          tag,
        });
      },
    },
    {
      accessorKey: 'children',
      enableSorting: false,
      header: 'Children',
      meta: {
        className: 'text-center',
      },
      cell: ({ row }) => {
        const tag = row.original;
        const childrenCount = tag.childCount ?? tag.children?.length ?? 0;
        return renderComponent(TagCountCell, {
          count: childrenCount,
          type: 'children',
          tag,
        });
      },
    },
    {
      id: 'actions',
      header: 'Actions',
      meta: {
        className: 'text-right',
      },
      enableHiding: false,
      cell: ({ row }) => {
        const tag = row.original;
        return renderComponent(TagActionsCell, {
          tag,
        });
      },
    },
  ];
}
