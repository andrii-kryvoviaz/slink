<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Repository;

use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\ValueObject\Audience;

interface ContentRepositoryInterface {
  /**
   * @return list<array{uuid: string, resourceId: string}>
   */
  public function getMediaPage(string $rootId, ?string $afterId, int $limit): array;

  /**
   * @param string[] $collectionIds
   * @return array<string, int>
   */
  public function countByCollectionIds(array $collectionIds, ?Audience $audience = null): array;

  /**
   * @param string[] $imageIds
   * @return array<string, string[]> Map of imageId => collectionIds[]
   */
  public function getCollectionIdsByImageIds(array $imageIds): array;

  /**
   * @return list<string>
   */
  public function getCollectionIdsAddedBy(string $imageId, string $userId): array;

  /**
   * @param string[] $imageIds
   * @return array<string, CollectionView[]> Map of imageId => CollectionView[]
   */
  public function getCollectionsByImageIds(array $imageIds): array;

  /**
   * @param string[] $collectionIds
   * @return array<string, string[]> Map of collectionId => imageIds[]
   */
  public function getFirstImageIdsByCollectionIds(array $collectionIds, int $limit = 5): array;

  /**
   * @return iterable<array{fileName: string, size: int}>
   */
  public function getOwnedImageFiles(string $collectionId): iterable;
}
