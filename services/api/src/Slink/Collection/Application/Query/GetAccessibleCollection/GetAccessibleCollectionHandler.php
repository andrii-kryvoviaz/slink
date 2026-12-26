<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetAccessibleCollection;

use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Share\Domain\Service\OwnerShareInfoResolverInterface;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetAccessibleCollectionHandler implements QueryHandlerInterface {
  public function __construct(
    private CollectionRepositoryInterface $collectionRepository,
    private OwnerShareInfoResolverInterface $ownerShareInfoResolver,
    private AuthorizationCheckerInterface $access,
    private VisibilityInterface $visibility,
  ) {
  }

  public function __invoke(GetAccessibleCollectionQuery $query, ?string $userId = null): ?Item {
    $collection = $this->collectionRepository->findById($query->getId());

    if ($collection === null) {
      return null;
    }

    if (!$this->access->isGranted(ResourceAccess::View, $collection->resource())) {
      return null;
    }

    $sharing = $this->ownerShareInfoResolver->resolve(
      $query->getId(),
      ID::fromUnknown($collection->getUserId()),
      ID::fromUnknown($userId),
    );

    $extra = ['isPublic' => $this->visibility->isPublic(ID::fromString($query->getId()))];

    if ($sharing !== null) {
      $extra['sharing'] = $sharing->toPayload();
    }

    return Item::fromEntity($collection, $extra);
  }
}
