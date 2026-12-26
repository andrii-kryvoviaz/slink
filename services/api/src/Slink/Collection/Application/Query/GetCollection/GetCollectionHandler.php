<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollection;

use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Share\Domain\Service\OwnerShareInfoResolverInterface;
use Slink\Shared\Application\Http\Item;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final readonly class GetCollectionHandler implements QueryHandlerInterface {
  public function __construct(
    private CollectionRepositoryInterface $collectionRepository,
    private Processor $processor,
    private OwnerShareInfoResolverInterface $ownerShareInfoResolver,
    private AuthorizationCheckerInterface $access,
    private NormalizerInterface $normalizer,
  ) {
  }

  public function __invoke(GetCollectionQuery $query, ?string $userId = null): ?Item {
    $collection = $this->collectionRepository->findById($query->getId());

    if ($collection === null) {
      return null;
    }

    if (!$this->access->isGranted(ResourceAccess::View, $collection->resource())) {
      return null;
    }

    $id = $collection->getUuid();
    $options = new Options(
      viewerUserId: $userId,
      explore: $this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED),
    );
    $shape = $this->processor->resources([$id], $options)[$id] ?? null;

    if ($shape === null) {
      return null;
    }

    $sharing = $this->ownerShareInfoResolver->resolve(
      $id,
      ID::fromUnknown($collection->getUserId()),
      ID::fromUnknown($userId),
    );

    if ($sharing !== null) {
      $shape['sharing'] = $this->normalizer->normalize($sharing->toPayload());
    }

    return Item::fromPayload('Collection', $shape);
  }
}
