<?php

declare(strict_types=1);

namespace Slink\Bookmark\Domain\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepositoryInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Slink\Bookmark\Domain\ValueObject\BookmarkStatus;
use Slink\Bookmark\Infrastructure\ReadModel\View\BookmarkView;

interface BookmarkRepositoryInterface extends ServiceEntityRepositoryInterface {
  public function add(BookmarkView $bookmark): void;

  public function remove(BookmarkView $bookmark): void;

  public function deleteByUserId(string $userId): void;

  public function oneById(string $id): BookmarkView;

  public function findById(string $id): ?BookmarkView;

  public function findByUserIdAndResourceId(string $userId, string $resourceId): ?BookmarkView;

  /**
   * @return Paginator<BookmarkView>
   */
  public function findByUserId(string $userId, int $limit, ?string $cursor = null): Paginator;

  public function countByUserId(string $userId): int;

  public function existsByUserId(string $userId): bool;

  public function countByResourceId(string $resourceId): int;

  public function isBookmarkedByUser(string $resourceId, string $userId): bool;

  public function getBookmarkStatus(string $resourceId, string $userId): BookmarkStatus;

  /**
   * @param array<string> $resourceIds
   * @return array<string>
   */
  public function getBookmarkedResourceIds(string $userId, array $resourceIds): array;

  /**
   * @param array<string> $resourceIds
   * @return array<string, int>
   */
  public function countByResourceIds(array $resourceIds): array;

  /**
   * @return Paginator<BookmarkView>
   */
  public function findByResourceId(string $resourceId, int $limit, ?string $cursor = null): Paginator;
}
