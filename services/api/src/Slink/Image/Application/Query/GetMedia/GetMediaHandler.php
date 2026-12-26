<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetMedia;

use Slink\Collection\Domain\ValueObject\ItemAccessContext;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Representation\Shape\Options;
use Slink\Representation\Shape\Processor;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Share\Domain\Exception\ShareExpiredException;
use Slink\Share\Domain\Exception\SharePasswordRequiredException;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Application\Security\Viewer;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetMediaHandler implements QueryHandlerInterface {
  public function __construct(
    private ImageRepositoryInterface $repository,
    private ItemRepositoryInterface $items,
    private VisibilityInterface $visibility,
    private Processor $processor,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  /**
   * @return array<string, mixed>
   * @throws NotFoundException
   */
  public function __invoke(GetMediaQuery $query, ?string $userId = null): array {
    $image = $this->repository->oneById($query->getId());

    if (!$this->access->isGranted(ResourceAccess::View, $image->resource())) {
      throw new NotFoundException();
    }

    $options = new Options(viewerUserId: $userId, collectionId: $this->sharedCollectionOf($image, $userId));

    return $this->processor->resources([$image->getUuid()], $options)[$image->getUuid()]
      ?? throw new NotFoundException();
  }

  private function sharedCollectionOf(ImageView $image, ?string $userId): ?string {
    $resource = $image->resource();
    $ownerId = $resource->ownerId();

    if ($ownerId === null || Viewer::fromIdentifier($userId)->owns($resource) || $this->opensPublic($resource)) {
      return null;
    }

    foreach ($this->items->getCollectionIdsAddedBy($image->getUuid(), $ownerId->toString()) as $collectionId) {
      if ($this->opensThrough($resource, $collectionId)) {
        return $collectionId;
      }
    }

    return null;
  }

  private function opensPublic(Resource $resource): bool {
    return $this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED) && $this->visibility->isPublic($resource->id());
  }

  private function opensThrough(Resource $resource, string $collectionId): bool {
    try {
      return $this->access->isGranted(
        ResourceAccess::View,
        new ItemAccessContext($resource, ID::fromString($collectionId)),
      );
    } catch (SharePasswordRequiredException|ShareExpiredException) {
      return false;
    }
  }
}
