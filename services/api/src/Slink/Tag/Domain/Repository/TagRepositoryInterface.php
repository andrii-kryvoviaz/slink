<?php

declare(strict_types=1);

namespace Slink\Tag\Domain\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepositoryInterface;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Tag\Domain\Filter\TagListFilter;
use Slink\Tag\Domain\ValueObject\TagParent;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;

interface TagRepositoryInterface extends ServiceEntityRepositoryInterface {
  public function add(TagView $tag): void;

  public function remove(TagView $tag): void;

  public function deleteByUserId(ID $userId): void;

  /**
   * @param ID $id
   * @return TagView
   * @throws NotFoundException
   * @throws NonUniqueResultException
   */
  public function oneById(ID $id): TagView;

  /**
   * @throws NotFoundException
   * @throws NonUniqueResultException
   */
  public function parent(?ID $id): ?TagParent;

  /**
   * @param string $name
   * @param ID $userId
   * @param ID|null $parentId
   * @return TagView|null
   * @throws NonUniqueResultException
   */
  public function findByNameAndParent(string $name, ID $userId, ?ID $parentId = null): ?TagView;

  /**
   * @param string $path
   * @param ID $userId
   * @return TagView|null
   * @throws NonUniqueResultException
   */
  public function findByPathAndUser(string $path, ID $userId): ?TagView;

  /**
   * @param int $page
   * @param TagListFilter $filter
   * @return Paginator<TagView>
   */
  public function getAllByPage(int $page, TagListFilter $filter): Paginator;

  /**
   * @param TagListFilter $filter
   * @return TagView[]
   */
  public function getAllByFilter(TagListFilter $filter): array;

  /**
   * @param ID $userId
   * @return TagView[]
   */
  public function findByUserId(ID $userId): array;

  /**
   * @param ID $parentId
   * @param ID $userId
   * @return TagView[]
   */
  public function findChildren(ID $parentId, ID $userId): array;

  /**
   * @param ID $parentId
   * @param ID $userId
   * @return array<string>
   */
  public function findChildIds(ID $parentId, ID $userId): array;

  public function updateDescendantPaths(string $oldPath, string $newPath, DateTime $updatedAt, ID $userId): void;

  /**
   * @param ID $userId
   * @return TagView[]
   */
  public function findRootTags(ID $userId): array;

  /**
   * @param ID $mediaId
   * @return TagView[]
   */
  public function findByMediaId(ID $mediaId): array;

  /**
   * @param list<string> $ids
   * @return list<TagView>
   */
  public function findByIds(array $ids): array;

  /**
   * @param array<string> $tagIds
   * @param ID $userId
   * @return TagView[]
   */
  public function findExactTagsByIds(array $tagIds, ID $userId): array;

  /**
   * @param ID[] $parentIds
   * @return TagView[]
   */
  public function findByParentIds(array $parentIds): array;

  /**
   * @param array<string> $tagPaths
   * @param ID $userId
   * @return TagView[]
   */
  public function findDescendantsByPaths(array $tagPaths, ID $userId): array;

  /**
   * @param array<string> $tagIds
   * @param ID $userId
   * @return TagView[]
   */
  public function findTagsWithDescendants(array $tagIds, ID $userId): array;
}