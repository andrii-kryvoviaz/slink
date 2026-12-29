import { FormattedDate } from '@slink/feature/Text';
import {
  type DataTableFeatures,
  renderComponent,
  renderSnippet,
} from '@slink/ui/components/data-table';
import type { ColumnDef } from '@tanstack/table-core';
import type { Snippet } from 'svelte';

import type { CollectionItem } from '@slink/api/Response';

import CollectionNameCell from './cells/CollectionNameCell.svelte';

export function columns(
  actions: Snippet<[CollectionItem]>,
): ColumnDef<DataTableFeatures, CollectionItem>[] {
  return [
    {
      id: 'name',
      accessorFn: (row) => row.collection.name,
      header: 'Name',
      meta: {
        className: 'sm:w-[300px]',
      },
      cell: ({ row }) => {
        return renderComponent(CollectionNameCell, {
          collection: row.original,
        });
      },
    },
    {
      id: 'itemCount',
      accessorFn: (row) => row.collection.itemCount,
      header: 'Items',
      meta: {
        className: 'text-center',
      },
      cell: ({ row }) => {
        return row.original.collection.itemCount;
      },
    },
    {
      accessorKey: 'description',
      header: 'Description',
      cell: ({ row }) => {
        const desc = row.original.description;
        if (!desc) return '\u2014';
        return desc.length > 80 ? `${desc.slice(0, 80)}\u2026` : desc;
      },
    },
    {
      accessorKey: 'createdAt',
      header: 'Created',
      cell: ({ row }) => {
        return renderComponent(FormattedDate, {
          date: row.original.createdAt.timestamp,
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
      cell: ({ row }) => renderSnippet(actions, row.original),
    },
  ];
}
