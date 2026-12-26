<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollectionItems;

use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Representation\Context\ItemContext;
use Slink\Representation\Processor\ItemProcessor;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Infrastructure\Pagination\CursorPaginator;

final readonly class GetCollectionItemsHandler implements QueryHandlerInterface {
  public function __construct(
    private CollectionItemRepositoryInterface $collectionItemRepository,
    private ItemProcessor $resourceProcessor,
    private CursorPaginator $cursorPaginator,
  ) {
  }

  public function __invoke(GetCollectionItemsQuery $query): Collection {
    $paginator = $this->collectionItemRepository->getCollectionItemsByCursor(
      $query->getCollectionId(),
      $query->getLimit(),
      $query->getCursor()
    );

    $items = iterator_to_array($paginator);
    $total = $this->collectionItemRepository->countCollectionItems($query->getCollectionId());

    $context = (new ItemContext())->withItems($items);

    if ($query->isScoped()) {
      $context = $context->withScopedCollection($query->getCollectionId());
    }

    $processedItems = $this->resourceProcessor->many($items, $context);
    $cursorResult = $this->cursorPaginator->paginate($processedItems, $query->getLimit());

    return Collection::fromCursorPaginator(
      $cursorResult,
      limit: $query->getLimit(),
      total: $total
    );
  }
}
