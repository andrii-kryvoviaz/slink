<?php

declare(strict_types=1);

namespace Slink\Media\Application\Query\GetMedia;

use Slink\Collection\Domain\ValueObject\ItemAccessContext;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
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
use Symfony\Component\Security\Core\Exception\InsufficientAuthenticationException;

final readonly class GetMediaHandler implements QueryHandlerInterface {
  public function __construct(
    private MediaStoreRepositoryInterface $mediaStore,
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
    $media = $this->find($query->getId());

    if ($media === null || !$this->access->isGranted(ResourceAccess::View, $media->resource())) {
      $this->refuse($userId);
    }

    $id = $media->aggregateRootId()->toString();
    $options = new Options(
      viewerUserId: $userId,
      collectionId: $this->sharedCollectionOf($media, $userId),
      detailed: Viewer::fromIdentifier($userId)->owns($media->resource()),
    );

    return $this->processor->resources([$id], $options)[$id] ?? throw new NotFoundException();
  }

  private function find(string $id): ?Media {
    try {
      return $this->mediaStore->get(ID::fromString($id));
    } catch (NotFoundException) {
      return null;
    }
  }

  /**
   * @throws NotFoundException
   * @throws InsufficientAuthenticationException
   */
  private function refuse(?string $userId): never {
    if ($userId === null && !$this->access->isGranted(GuestAccessVoter::GUEST_VIEW_ALLOWED)) {
      throw new InsufficientAuthenticationException();
    }

    throw new NotFoundException();
  }

  private function sharedCollectionOf(Media $media, ?string $userId): ?string {
    $resource = $media->resource();
    $ownerId = $resource->ownerId();

    if ($ownerId === null || Viewer::fromIdentifier($userId)->owns($resource) || $this->opensPublic($resource)) {
      return null;
    }

    foreach ($this->items->getCollectionIdsAddedBy($media->aggregateRootId()->toString(), $ownerId->toString()) as $collectionId) {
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
