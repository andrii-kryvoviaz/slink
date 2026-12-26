<?php

declare(strict_types=1);

namespace Slink\Collection\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\Tools\Pagination\Paginator;
use Ramsey\Uuid\UuidInterface;
use Slink\Collection\Domain\Enum\ItemType;
use Slink\Collection\Domain\Repository\CollectionItemRepositoryInterface;
use Slink\Collection\Domain\ValueObject\CollectionItem;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionItemView;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Pagination\CursorPaginationTrait;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;

final class CollectionItemRepository extends AbstractRepository implements CollectionItemRepositoryInterface {
  use CursorPaginationTrait;
  static protected function entityClass(): string {
    return CollectionItemView::class;
  }

  public function getCollectionItemsByCursor(
    string $collectionId,
    int $limit,
    ?string $cursor = null
  ): Paginator {
    $qb = $this->createQueryBuilder('ci')
      ->join('ci.collection', 'c')
      ->where('c.uuid = :collectionId')
      ->setParameter('collectionId', $collectionId)
      ->orderBy('ci.addedAt', 'DESC')
      ->addOrderBy('ci.uuid', 'DESC')
      ->setMaxResults($limit + 1);

    if ($cursor) {
      $this->applyCursorPagination($qb, $cursor, 'addedAt', 'desc', 'uuid', 'ci');
    }

    return new Paginator($qb->getQuery(), false);
  }

  public function countCollectionItems(string $collectionId): int {
    return (int) $this->createQueryBuilder('ci')
      ->select('COUNT(ci.uuid)')
      ->join('ci.collection', 'c')
      ->where('c.uuid = :collectionId')
      ->setParameter('collectionId', $collectionId)
      ->getQuery()
      ->getSingleScalarResult();
  }

  public function add(CollectionItemView $item): void {
    $this->getEntityManager()->persist($item);
  }

  public function remove(CollectionItemView $item): void {
    $this->getEntityManager()->remove($item);
  }

  public function findByCollectionAndItemId(string $collectionId, string $itemId): ?CollectionItemView {
    return $this->createQueryBuilder('ci')
      ->join('ci.collection', 'c')
      ->where('c.uuid = :collectionId')
      ->andWhere('ci.itemId = :itemId')
      ->setParameter('collectionId', $collectionId)
      ->setParameter('itemId', $itemId)
      ->getQuery()
      ->getOneOrNullResult();
  }

  public function removeByItemId(string $itemId): void {
    foreach ($this->findBy(['itemId' => $itemId]) as $item) {
      $this->getEntityManager()->remove($item);
    }
  }

  /**
   * @return array<CollectionItemView>
   */
  public function getByCollectionId(string $collectionId): array {
    return $this->createQueryBuilder('ci')
      ->join('ci.collection', 'c')
      ->where('c.uuid = :collectionId')
      ->setParameter('collectionId', $collectionId)
      ->getQuery()
      ->getResult();
  }

  /**
   * @return list<CollectionItem>
   */
  public function getItemsForHydration(string $collectionId): array {
    /** @var list<array{itemId: UuidInterface, itemType: ItemType, position: float, addedAt: DateTime}> $rows */
    $rows = $this->createQueryBuilder('ci')
      ->select('ci.itemId AS itemId', 'ci.itemType AS itemType', 'ci.position AS position', 'ci.addedAt AS addedAt')
      ->where('IDENTITY(ci.collection) = :collectionId')
      ->setParameter('collectionId', $collectionId)
      ->getQuery()
      ->getArrayResult();

    return array_map(
      static fn(array $row): CollectionItem => CollectionItem::create(
        ID::fromString($row['itemId']->toString()),
        $row['itemType'],
        $row['position'],
        $row['addedAt'],
      ),
      $rows,
    );
  }

  /**
   * @return array<CollectionItemView>
   */
  public function getByCollectionIdSorted(string $collectionId): array {
    return $this->createQueryBuilder('ci')
      ->join('ci.collection', 'c')
      ->where('c.uuid = :collectionId')
      ->setParameter('collectionId', $collectionId)
      ->orderBy('ci.position', 'ASC')
      ->getQuery()
      ->getResult();
  }

  /**
   * @return iterable<array{fileName: string, size: int}>
   */
  public function getOwnedImageFiles(string $collectionId): iterable {
    $rows = $this->createQueryBuilder('ci')
      ->select('i.attributes.fileName AS fileName', 'i.metadata.size AS size')
      ->join('ci.collection', 'c')
      ->join('c.resource', 'cr')
      ->join(ImageView::class, 'i', 'WITH', 'i.uuid = ci.itemId')
      ->join('i.resource', 'ir')
      ->where('c.uuid = :collectionId')
      ->andWhere('ir.user = cr.user')
      ->andWhere('ci.itemType = :type')
      ->setParameter('collectionId', $collectionId)
      ->setParameter('type', ItemType::Image)
      ->orderBy('ci.position', 'ASC')
      ->getQuery()
      ->toIterable();

    foreach ($rows as $row) {
      yield $row;
    }
  }

  public function countByCollectionId(string $collectionId): int {
    return (int) $this->createQueryBuilder('ci')
      ->select('COUNT(ci.uuid)')
      ->join('ci.collection', 'c')
      ->where('c.uuid = :collectionId')
      ->setParameter('collectionId', $collectionId)
      ->getQuery()
      ->getSingleScalarResult();
  }

  public function existsByCollectionId(string $collectionId): bool {
    $result = $this->createQueryBuilder('ci')
      ->select('1')
      ->join('ci.collection', 'c')
      ->where('c.uuid = :collectionId')
      ->setParameter('collectionId', $collectionId)
      ->setMaxResults(1)
      ->getQuery()
      ->getOneOrNullResult();

    return (bool) $result;
  }

  public function countByCollectionIds(array $collectionIds): array {
    if (empty($collectionIds)) {
      return [];
    }

    $results = $this->createQueryBuilder('ci')
      ->select('c.uuid as collectionId, COUNT(ci.uuid) as itemCount')
      ->join('ci.collection', 'c')
      ->where('c.uuid IN (:collectionIds)')
      ->setParameter('collectionIds', $collectionIds)
      ->groupBy('c.uuid')
      ->getQuery()
      ->getResult();

    $counts = [];
    foreach ($results as $row) {
      $counts[(string) $row['collectionId']] = (int) $row['itemCount'];
    }

    return $counts;
  }

  public function getCollectionIdsByImageIds(array $imageIds): array {
    if (empty($imageIds)) {
      return [];
    }

    $results = $this->createQueryBuilder('ci')
      ->select('ci.itemId, c.uuid as collectionId')
      ->join('ci.collection', 'c')
      ->where('ci.itemId IN (:imageIds)')
      ->setParameter('imageIds', $imageIds)
      ->getQuery()
      ->getResult();

    $map = [];
    foreach ($results as $row) {
      $imageId = (string) $row['itemId'];
      $map[$imageId][] = (string) $row['collectionId'];
    }

    return $map;
  }

  public function getCollectionsByImageIds(array $imageIds): array {
    if (empty($imageIds)) {
      return [];
    }

    $results = $this->createQueryBuilder('ci')
      ->addSelect('c')
      ->join('ci.collection', 'c')
      ->where('ci.itemId IN (:imageIds)')
      ->setParameter('imageIds', $imageIds)
      ->getQuery()
      ->getResult();

    $map = [];
    foreach ($results as $item) {
      $map[$item->getItemId()][] = $item->getCollection();
    }

    return $map;
  }

  public function getFirstImageIdsByCollectionIds(array $collectionIds, int $limit = 5): array {
    if (empty($collectionIds)) {
      return [];
    }

    $results = $this->createQueryBuilder('ci')
      ->select('c.uuid as collectionId, ci.itemId, ci.position')
      ->join('ci.collection', 'c')
      ->where('c.uuid IN (:collectionIds)')
      ->andWhere('ci.itemType = :imageType')
      ->setParameter('collectionIds', $collectionIds)
      ->setParameter('imageType', 'image')
      ->orderBy('c.uuid', 'ASC')
      ->addOrderBy('ci.position', 'ASC')
      ->getQuery()
      ->getResult();

    $grouped = [];
    foreach ($results as $row) {
      $collectionId = (string) $row['collectionId'];
      if (!isset($grouped[$collectionId])) {
        $grouped[$collectionId] = [];
      }
      if (count($grouped[$collectionId]) < $limit) {
        $grouped[$collectionId][] = (string) $row['itemId'];
      }
    }

    return $grouped;
  }
}
