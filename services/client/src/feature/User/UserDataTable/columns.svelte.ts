import {
  UserActions,
  UserCell,
  UserRoleCell,
  UserStatusCell,
  UserUsernameCell,
} from '@slink/feature/User';
import {
  type DataTableFeatures,
  renderComponent,
} from '@slink/ui/components/data-table';
import type { ColumnDef } from '@tanstack/table-core';

import type { UserListingItem } from '@slink/api/Response';

import { account } from '@slink/lib/auth/account.svelte';

export function createUserColumns(): ColumnDef<
  DataTableFeatures,
  UserListingItem
>[] {
  return [
    {
      accessorKey: 'displayName',
      header: 'User',
      cell: ({ row }) => {
        const user = row.original;
        return renderComponent(UserCell, { user });
      },
    },
    {
      accessorKey: 'username',
      header: 'Username',
      cell: ({ row }) => {
        const username = row.getValue('username') as string | null;
        return renderComponent(UserUsernameCell, { username });
      },
    },
    {
      accessorKey: 'status',
      header: 'Status',
      meta: {
        className: 'min-w-[120px]',
      },
      cell: ({ row }) => {
        const user = row.original;
        const isCurrentUser = account.is(user.id);
        return renderComponent(UserStatusCell, { user, isCurrentUser });
      },
    },
    {
      accessorKey: 'roles',
      header: 'Roles',
      meta: {
        className: 'min-w-[100px]',
      },
      cell: ({ row }) => {
        const user = row.original;
        return renderComponent(UserRoleCell, { user });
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
        const user = row.original;
        return renderComponent(UserActions, { user });
      },
    },
  ];
}
