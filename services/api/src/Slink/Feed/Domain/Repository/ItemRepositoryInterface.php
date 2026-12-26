<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Repository;

use Doctrine\ORM\Tools\Pagination\Paginator;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Feed\Domain\ValueObject\FeedItemFilter;
use Slink\Feed\Domain\ValueObject\ItemCursor;
use Slink\Shared\Domain\ValueObject\ID;

interface ItemRepositoryInterface {
  public function add(Item $item): void;

  public function remove(Item $item): void;

  public function withdraw(ID $resourceId): bool;

  public function findByResource(string $rootId, string $resourceId): ?Item;

  /**
   * @param list<string> $resourceIds
   * @return array<string, Item> Map of resourceId => Item
   */
  public function findByResources(string $rootId, array $resourceIds): array;

  public function findById(string $rootId, string $itemId): ?Item;

  public function findNeighbour(Item $anchor, Item $moved, bool $above): ?Item;

  /**
   * @return list<Item>
   */
  public function getInPositionOrder(string $rootId): array;

  /**
   * @return list<array{uuid: string, resourceId: string}>
   */
  public function getMediaPage(string $rootId, ?string $afterId, int $limit): array;

  /**
   * @return Paginator<Item>
   */
  public function getCollectionItemsByCursor(string $collectionId, int $limit, ?string $cursor = null, ?Audience $audience = null): Paginator;

  public function countCollectionItems(string $collectionId, ?Audience $audience = null): int;

  public function countByCollectionId(string $collectionId): int;

  public function existsByCollectionId(string $collectionId): bool;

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

  /**
   * @return list<Item>
   */
  public function getFeedPage(Feed $feed, FeedItemFilter $filter, int $limit, ?ItemCursor $cursor = null): array;

  public function countFeed(Feed $feed, FeedItemFilter $filter): int;

  /**
   * @param string[] $feedIds
   * @return array<string, int>
   */
  public function countByFeedIds(array $feedIds, ?Audience $audience = null): array;
}
