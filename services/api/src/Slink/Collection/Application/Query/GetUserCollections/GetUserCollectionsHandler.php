<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetUserCollections;

use Slink\Collection\Domain\Filter\CollectionListFilter;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Representation\Shape\Processor;
use Slink\Shared\Application\Http\Collection;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Pagination\CursorPaginator;

final readonly class GetUserCollectionsHandler implements QueryHandlerInterface {
  public function __construct(
    private CollectionRepositoryInterface $collectionRepository,
    private Processor $processor,
    private CursorPaginator $cursorPaginator,
  ) {
  }

  public function __invoke(GetUserCollectionsQuery $query, string $userId): Collection {
    $filter = new CollectionListFilter(
      limit: $query->getLimit(),
      userId: $userId,
      searchTerm: $query->getSearchTerm(),
      cursor: $query->getCursor(),
    );

    $paginator = $this->cursorPaginator->paginate(
      iterator_to_array($this->collectionRepository->getByUserId($filter), preserve_keys: false),
      $query->getLimit(),
    );
    $views = [];
    $nextCursor = null;

    if ($paginator !== null) {
      $views = iterator_to_array($paginator->items, preserve_keys: false);
      $nextCursor = $paginator->nextCursor?->encode();
    }

    $ids = array_map(static fn (CollectionView $collection): string => $collection->getUuid(), $views);
    $shapes = $this->processor->resources($ids, Audience::member(ID::fromString($userId)));
    $items = [];

    foreach ($ids as $id) {
      if (isset($shapes[$id])) {
        $items[] = Item::fromPayload('Collection', $shapes[$id]);
      }
    }

    return new Collection(
      page: null,
      limit: $query->getLimit(),
      total: $this->collectionRepository->countByUserId($filter),
      data: $items,
      nextCursor: $nextCursor,
    );
  }
}
