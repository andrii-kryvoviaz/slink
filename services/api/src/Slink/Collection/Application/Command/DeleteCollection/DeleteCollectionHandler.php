<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Command\DeleteCollection;

use Slink\Collection\Domain\Exception\CollectionAccessDeniedException;
use Slink\Collection\Domain\Repository\CollectionStoreRepositoryInterface;
use Slink\Feed\Application\Service\Explore;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Media\Domain\Media;
use Slink\Media\Domain\Repository\MediaStoreRepositoryInterface;
use Slink\Resource\Domain\Enum\ResourceAccess;
use Slink\Shared\Application\Command\CommandHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class DeleteCollectionHandler implements CommandHandlerInterface {
  private const int PAGE_SIZE = 100;

  public function __construct(
    private CollectionStoreRepositoryInterface $collectionStore,
    private ContentRepositoryInterface $items,
    private MediaStoreRepositoryInterface $mediaStore,
    private AuthorizationCheckerInterface $access,
    private Explore $explore,
  ) {
  }

  public function __invoke(DeleteCollectionCommand $command): void {
    $collection = $this->collectionStore->get(ID::fromString($command->getId()));

    if (!$this->access->isGranted(ResourceAccess::Delete, $collection->resource())) {
      throw new CollectionAccessDeniedException();
    }

    if ($command->shouldDeleteImages()) {
      $this->explore->remove(ID::fromString($command->getId()));
      $this->deleteImages($command->getId());
    }

    $collection->delete();

    $this->collectionStore->store($collection);
  }

  private function deleteImages(string $collectionId): void {
    $afterId = null;

    do {
      $page = $this->items->getMediaPage($collectionId, $afterId, self::PAGE_SIZE);
      $this->deletePage(array_column($page, 'resourceId'));
      $afterId = array_last($page)['uuid'] ?? null;
    } while ($afterId !== null);
  }

  /**
   * @param list<string> $ids
   */
  private function deletePage(array $ids): void {
    /** @var Media $media */
    foreach ($this->mediaStore->getByIds($ids)->values() as $media) {
      if (!$this->access->isGranted(ResourceAccess::Delete, $media->resource())) {
        continue;
      }

      $media->delete();
      $this->mediaStore->store($media);
    }
  }
}
