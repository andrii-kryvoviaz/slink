<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollection;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetCollectionHandler implements QueryHandlerInterface {
  public function __construct(
    private CollectionRepositoryInterface $collectionRepository,
    private ItemRepositoryInterface $items,
    private AuthorizationCheckerInterface $access,
    private VisibilityInterface $visibility,
  ) {
  }

  public function __invoke(GetCollectionQuery $query, string $userId): ?Item {
    $collection = $this->collectionRepository->findById($query->getId());

    if ($collection === null) {
      return null;
    }

    if (!$this->access->isGranted(ResourceAccess::Edit, $collection->resource())) {
      throw new CollectionAccessDeniedException();
    }

    $itemCount = $this->items->countByCollectionId($query->getId());

    return Item::fromEntity($collection, [
      'itemCount' => $itemCount,
      'isPublic' => $this->visibility->isPublic(ID::fromString($query->getId())),
    ]);
  }
}
