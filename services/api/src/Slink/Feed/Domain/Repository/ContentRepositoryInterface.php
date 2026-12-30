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
   * @return list<string>
   */
  public function getCollectionIdsAddedBy(string $mediaId, string $userId): array;

  /**
   * @return list<string>
   */
  public function getCollectionIdsHolding(string $mediaId): array;

  /**
   * @param string[] $mediaIds
   * @return array<string, CollectionView[]> Map of mediaId => CollectionView[]
   */
  public function getCollectionsByMediaIds(array $mediaIds): array;

  /**
   * @param string[] $collectionIds
   * @return array<string, string[]> Map of collectionId => mediaIds[]
   */
  public function getFirstMediaIdsByCollectionIds(array $collectionIds, int $limit = 5): array;

  /**
   * @return iterable<array{fileName: string, size: int}>
   */
  public function getOwnedFiles(string $collectionId): iterable;
}
