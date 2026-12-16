<script lang="ts">
  import { Listing } from '@slink/feeds/core/context';
  import { PageSizeSelect } from '@slink/ui/components/data-table';
  import { TablePagination } from '@slink/ui/components/table-pagination';
  import type { Snippet } from 'svelte';

  import { use } from '@slink/lib/state/use';

  import * as layout from './state.svelte';

  interface Props {
    sizes?: number[];
    children?: Snippet;
  }

  let { sizes = [12, 24, 48, 96], children }: Props = $props();

  const { feed, table: settings } = use(Listing);
  const state = use(layout.Layout);
  const active = $derived(state.active);
  const pages = $derived(feed.pages);
  const trailing = $derived(Boolean(active?.pageSize || active?.columns));

  function resize(size: number) {
    if (settings) settings.pageSize = size;
  }
</script>

{#if children || trailing}
  <div class="flex flex-col gap-4 lg:flex-row lg:items-center">
    {#if children}
      <div class="order-2 lg:order-1 flex-1 min-w-0">
        {@render children()}
      </div>
    {/if}

    {#if active?.columns}
      <div class="order-2 lg:order-1 flex items-center gap-4">
        <TablePagination
          currentPageIndex={pages.currentPage - 1}
          totalPages={pages.totalPages}
          canPreviousPage={pages.canPrevPage}
          canNextPage={pages.canNextPage}
          totalItems={pages.total}
          pageSize={pages.size}
          loading={feed.status.loading}
          disablePageSelection={true}
          onPageChange={(page) => {
            if (page !== feed.pages.currentPage) void feed.page(page);
          }}
        />
      </div>
    {/if}

    {#if trailing}
      <div
        class="order-1 lg:order-2 lg:ml-auto flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-end"
      >
        {#if active?.pageSize}
          <PageSizeSelect
            pageSize={pages.size}
            options={sizes}
            onPageSizeChange={resize}
          />
        {/if}
        {#if active?.columns}
          {@render active.columns()}
        {/if}
      </div>
    {/if}
  </div>
{/if}
