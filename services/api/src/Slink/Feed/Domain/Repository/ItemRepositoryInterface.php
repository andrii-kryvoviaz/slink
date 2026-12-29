<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Repository;

use Slink\Feed\Domain\Enum\Side;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Feed\Domain\ValueObject\FeedItemFilter;
use Slink\Feed\Domain\ValueObject\ItemCursor;
use Slink\Shared\Domain\ValueObject\ID;

interface ItemRepositoryInterface {
  public function add(Item $item): void;

  public function remove(Item $item): void;

  /**
   * @param list<Item> $removed
   * @param list<Item> $added
   */
  public function replace(array $removed, array $added): void;

  public function withdraw(ID $resourceId): bool;

  public function shows(Feed $feed, string $resourceId, Audience $audience): bool;

  public function findByResource(string $rootId, string $resourceId): ?Item;

  /**
   * @param list<string> $resourceIds
   * @return array<string, Item> Map of resourceId => Item
   */
  public function findByResources(string $rootId, array $resourceIds): array;

  /**
   * @param list<string> $resourceIds
   * @return array<string, array<string, Item>> Map of resourceId => collectionId => Item
   */
  public function findInCollections(array $resourceIds): array;

  public function findById(string $rootId, string $itemId): ?Item;

  /**
   * @param list<string> $itemIds
   * @return list<Item>
   */
  public function findMembers(string $feedId, array $itemIds): array;

  public function findByGroup(string $groupId): ?Item;

  public function findNeighbour(Item $anchor, Item $moved, Side $side): ?Item;

  /**
   * @param list<string>|null $itemIds
   */
  public function reassign(string $feedId, string $targetId, ?array $itemIds = null): int;

  public function renumber(Item $anchor, Item $moved): void;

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
