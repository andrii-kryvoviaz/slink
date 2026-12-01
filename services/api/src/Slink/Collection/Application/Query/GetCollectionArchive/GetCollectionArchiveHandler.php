<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Query\GetCollectionArchive;

use Slink\Collection\Domain\Enum\CollectionAccess;
use Slink\Collection\Domain\Enum\ItemType;
use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Collection\Domain\Repository\CollectionRepositoryInterface;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\CollectionArchiveEntry;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Shared\Application\Query\QueryHandlerInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

final readonly class GetCollectionArchiveHandler implements QueryHandlerInterface {
  private const int BATCH_SIZE = 200;
  private const int MIN_NAME_PADDING = 4;

  public function __construct(
    private CollectionRepositoryInterface $collectionRepository,
    private CollectionItemRepositoryInterface $collectionItemRepository,
    private ImageRepositoryInterface $imageRepository,
    private AuthorizationCheckerInterface $access,
  ) {
  }

  public function __invoke(GetCollectionArchiveQuery $query): ?CollectionArchive {
    $collection = $this->collectionRepository->findById($query->getCollectionId());

    if ($collection === null) {
      return null;
    }

    if (!$this->access->isGranted(CollectionAccess::View, $collection)) {
      return null;
    }

    $imageIds = $this->imageIds($query->getCollectionId());

    if ($imageIds === []) {
      return null;
    }

    $entries = $this->buildEntries($imageIds, ID::fromString($collection->getUserId()));

    if ($entries === []) {
      return null;
    }

    return new CollectionArchive($collection->getName(), $entries);
  }

  /**
   * @return list<string>
   */
  private function imageIds(string $collectionId): array {
    $imageIds = [];
    $page = 1;

    do {
      $items = $this->collectionItemRepository->getByCollectionIdPaginated(
        $collectionId,
        $page,
        self::BATCH_SIZE,
      );

      foreach ($items as $item) {
        if ($item->getItemType() !== ItemType::Image) {
          continue;
        }

        $imageIds[] = $item->getItemId();
      }

      $page++;
    } while (count($items) === self::BATCH_SIZE);

    return $imageIds;
  }

  /**
   * @param list<string> $imageIds
   * @return list<CollectionArchiveEntry>
   */
  private function buildEntries(array $imageIds, ID $ownerId): array {
    $padding = max(self::MIN_NAME_PADDING, strlen((string) count($imageIds)));
    $entries = [];

    foreach (array_chunk($imageIds, self::BATCH_SIZE) as $chunk) {
      $images = $this->indexById($this->imageRepository->findByIds($chunk));

      foreach ($chunk as $imageId) {
        $image = $images[$imageId] ?? null;

        if ($image === null || !$image->isOwnedBy($ownerId)) {
          continue;
        }

        $entries[] = new CollectionArchiveEntry(
          storageFileName: $image->getFileName(),
          archiveFileName: sprintf(
            '%0' . $padding . 'd-%s',
            count($entries) + 1,
            $image->getFileName(),
          ),
        );
      }
    }

    return $entries;
  }

  /**
   * @param ImageView[] $images
   * @return array<string, ImageView>
   */
  private function indexById(array $images): array {
    $indexed = [];

    foreach ($images as $image) {
      $indexed[$image->getUuid()] = $image;
    }

    return $indexed;
  }
}
