<?php

declare(strict_types=1);

namespace Slink\Image\Application\Query\GetMedia;

use Slink\Collection\Domain\ValueObject\ItemAccessContext;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Domain\Service\ImageAnalyzerInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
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
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Security\Voter\GuestAccessVoter;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\InsufficientAuthenticationException;

final readonly class GetMediaHandler implements QueryHandlerInterface {
  public function __construct(
    private ImageRepositoryInterface $repository,
    private ItemRepositoryInterface $items,
    private VisibilityInterface $visibility,
    private Processor $processor,
    private AuthorizationCheckerInterface $access,
    private ImageAnalyzerInterface $imageAnalyzer,
    private StorageInterface $storage,
  ) {
  }

  /**
   * @return array<string, mixed>
   * @throws NotFoundException
   */
  public function __invoke(GetMediaQuery $query, ?string $userId = null): array {
    $image = $this->find($query->getId());

    if ($image === null || !$this->access->isGranted(ResourceAccess::View, $image->resource())) {
      $this->refuse($userId);
    }

    $options = new Options(viewerUserId: $userId, collectionId: $this->sharedCollectionOf($image, $userId));

    $media = $this->processor->resources([$image->getUuid()], $options)[$image->getUuid()]
      ?? throw new NotFoundException();

    if (!Viewer::fromIdentifier($userId)->owns($image->resource())) {
      return $media;
    }

    return [...$media, ...$this->details($image)];
  }

  private function find(string $id): ?MediaView {
    try {
      return $this->repository->oneById($id);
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

  /**
   * @return array<string, mixed>
   */
  private function details(MediaView $image): array {
    $mimeType = $image->getMimeType();

    return [
      'supportsResize' => $this->imageAnalyzer->supportsResize($mimeType),
      'supportsFormatConversion' => $this->imageAnalyzer->supportsFormatConversion($mimeType),
      'isAnimated' => $this->isAnimated($image, $mimeType),
      'src' => '/api/media/' . $image->getFileName(),
    ];
  }

  private function isAnimated(MediaView $image, string $mimeType): bool {
    if (!$this->imageAnalyzer->supportsAnimation($mimeType)) {
      return false;
    }

    $content = $this->storage->images()->read($image->key());

    if ($content === null) {
      return false;
    }

    return $this->imageAnalyzer->isAnimated($content);
  }

  private function sharedCollectionOf(MediaView $image, ?string $userId): ?string {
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
