<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollectionItemsExists;

use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Shared\Application\Query\QueryHandlerInterface;

final readonly class GetCollectionItemsExistsHandler implements QueryHandlerInterface {
  public function __construct(
    private ItemRepositoryInterface $items,
  ) {
  }

  public function __invoke(GetCollectionItemsExistsQuery $query): bool {
    return $this->items->existsByCollectionId($query->getCollectionId());
  }
}
