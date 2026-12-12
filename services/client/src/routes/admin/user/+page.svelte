<script lang="ts">
  import {
    EmptyState,
    PageHeader,
    ViewModeToggle,
  } from '@slink/feature/Layout';
  import { UserGridView, UsersSkeleton } from '@slink/feature/User';
  import { createUserColumns } from '@slink/feature/User/UserDataTable/columns.svelte';
  import * as Feed from '@slink/feeds/core';
  import { DataTable } from '@slink/ui/components/data-table';

  import { fade } from 'svelte/transition';

  import { supportedViewModes } from '@slink/lib/settings';
  import * as listings from '@slink/lib/state/feed/listings';

  import type { PageProps } from './$types';

  let { data }: PageProps = $props();

  const settings = $derived(data.settings);
  const loggedInUser = $derived(data.user);

  const { feed } = listings.users.open(data);
  const columns = createUserColumns({ getLoggedInUser: () => loggedInUser });
</script>

<svelte:head>
  <title>Users | Slink Admin</title>
</svelte:head>

<Feed.Root {feed}>
  <div class="min-h-full p-6 w-full">
    <div class="mx-auto w-full">
      <div in:fade={{ duration: 400, delay: 100 }}>
        <PageHeader>
          {#snippet title()}Users{/snippet}
          {#snippet subtitle()}Manage user accounts and permissions{/snippet}
          {#snippet actions()}
            <ViewModeToggle
              value={settings.userAdmin.viewMode}
              modes={supportedViewModes.userAdmin}
              on={{
                change: (mode) => {
                  settings.userAdmin.viewMode = mode;
                },
              }}
            />
          {/snippet}
        </PageHeader>
      </div>

      <div in:fade={{ duration: 400, delay: 200 }}>
        <Feed.Layout mode={settings.userAdmin.viewMode}>
          <Feed.Mode is="grid">
            <div class="min-h-100 w-full">
              <UserGridView users={feed.items} {loggedInUser} />
            </div>
          </Feed.Mode>
          <Feed.Table is="list" {columns}>
            {#snippet children(usersTable)}
              <DataTable table={usersTable} isLoading={feed.status.loading} />
            {/snippet}
          </Feed.Table>
          <Feed.Toolbar />
          <Feed.Content>
            {#snippet loading(mode)}
              <UsersSkeleton
                viewMode={mode === 'list' ? 'list' : 'grid'}
                count={12}
              />
            {/snippet}
            {#snippet empty()}
              <EmptyState
                kind="no-results"
                icon="heroicons:users"
                title="No users found"
                description="There are no users in the system yet."
              />
            {/snippet}
            {#snippet more()}
              <Feed.More class="mt-6" />
            {/snippet}
          </Feed.Content>
        </Feed.Layout>
      </div>
    </div>
  </div>
</Feed.Root>
