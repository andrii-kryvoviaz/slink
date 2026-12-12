<script lang="ts">
  import { TablePagination } from '@slink/ui/components/table-pagination';

  import { plural } from '#lib/utils/i18n/index.js';

  import type { ShareListItemResponse } from '@slink/api/Response/Share/ShareListItemResponse';

  import { publishedLinks } from './ImageSharesPanel.theme';
  import PublishedLinkItem from './PublishedLinkItem.svelte';

  interface Props {
    items: ShareListItemResponse[];
    onUnpublished: (id: string) => Promise<void> | void;
  }

  let { items, onUnpublished }: Props = $props();

  const limits = { page: 10 } as const;

  let requestedPage = $state(0);

  const count = $derived(items.length);
  const totalPages = $derived(Math.ceil(count / limits.page));
  const pageIndex = $derived(
    Math.min(requestedPage, Math.max(totalPages - 1, 0)),
  );
  const pageItems = $derived(
    items.slice(pageIndex * limits.page, pageIndex * limits.page + limits.page),
  );

  const theme = publishedLinks();
</script>

{#if count > 0}
  <div>
    <div class={theme.header()}>
      <div>
        <h2 class={theme.title()}>Published Links</h2>
        <p class={theme.subtitle()}>
          {plural(count, ['# active link', '# active links'])} for this image
        </p>
      </div>

      {#if totalPages > 1}
        <div class={theme.pagination()}>
          <TablePagination
            variant="neutral"
            currentPageIndex={pageIndex}
            {totalPages}
            canPreviousPage={pageIndex > 0}
            canNextPage={pageIndex < totalPages - 1}
            totalItems={count}
            pageSize={limits.page}
            onPageChange={(page) => (requestedPage = page - 1)}
          />
        </div>
      {/if}
    </div>

    <div class={theme.list()}>
      {#each pageItems as share (share.shareId)}
        <PublishedLinkItem {share} {onUnpublished} />
      {/each}
    </div>
  </div>
{/if}
