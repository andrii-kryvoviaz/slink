<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\ReadModel\Repository;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Feed\Domain\ValueObject\FeedItemFilter;
use Slink\Feed\Domain\ValueObject\ItemCursor;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Pagination\CursorPaginationTrait;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;
use Slink\Shared\Infrastructure\Search\Search;
use Slink\User\Domain\Enum\UserStatus;

final class ItemRepository extends AbstractRepository implements ItemRepositoryInterface {
  use CursorPaginationTrait;
  use Listed;
  use Search;

  static protected function entityClass(): string {
    return Item::class;
  }

  public function add(Item $item): void {
    $this->getEntityManager()->persist($item);
  }

  public function remove(Item $item): void {
    $this->getEntityManager()->remove($item);
  }

  public function withdraw(ID $resourceId): bool {
    $withdrawn = $this->getEntityManager()->getConnection()->executeStatement(
      'DELETE FROM item WHERE resource_id = ? AND root_id IN (SELECT uuid FROM feed WHERE type = ?)',
      [$resourceId->toString(), FeedType::Explore->value],
    );

    return (int) $withdrawn > 0;
  }

  public function findByResource(string $rootId, string $resourceId): ?Item {
    return $this->createQueryBuilder('i')
      ->where('IDENTITY(i.root) = :rootId')
      ->andWhere('IDENTITY(i.resource) = :resourceId')
      ->setParameter('rootId', $rootId)
      ->setParameter('resourceId', $resourceId)
      ->getQuery()
      ->getOneOrNullResult();
  }

  public function findByResources(string $rootId, array $resourceIds): array {
    if ($resourceIds === []) {
      return [];
    }

    $items = $this->createQueryBuilder('i')
      ->addSelect('r')
      ->join('i.resource', 'r')
      ->where('IDENTITY(i.root) = :rootId')
      ->andWhere('IDENTITY(i.resource) IN (:resourceIds)')
      ->setParameter('rootId', $rootId)
      ->setParameter('resourceIds', $resourceIds)
      ->getQuery()
      ->getResult();

    return array_combine(array_map(static fn (Item $item): string => $item->getResourceId(), $items), $items);
  }

  public function findById(string $rootId, string $itemId): ?Item {
    return $this->createQueryBuilder('i')
      ->where('IDENTITY(i.root) = :rootId')
      ->andWhere('i.uuid = :itemId')
      ->setParameter('rootId', $rootId)
      ->setParameter('itemId', $itemId)
      ->getQuery()
      ->getOneOrNullResult();
  }

  public function findNeighbour(Item $anchor, Item $moved, bool $above): ?Item {
    $side = '<';
    $order = 'DESC';

    if ($above) {
      $side = '>';
      $order = 'ASC';
    }

    return $this->createQueryBuilder('i')
      ->join(Item::class, 'anchor', 'WITH', 'anchor.uuid = :anchorId AND anchor.root = i.root')
      ->where("i.position {$side} anchor.position OR (i.position = anchor.position AND i.uuid {$side} anchor.uuid)")
      ->andWhere('i.uuid != :movedId')
      ->setParameter('anchorId', $anchor->getUuid())
      ->setParameter('movedId', $moved->getUuid())
      ->orderBy('i.position', $order)
      ->addOrderBy('i.uuid', $order)
      ->setMaxResults(1)
      ->getQuery()
      ->getOneOrNullResult();
  }

  public function getInPositionOrder(string $rootId): array {
    return $this->createQueryBuilder('i')
      ->where('IDENTITY(i.root) = :rootId')
      ->setParameter('rootId', $rootId)
      ->orderBy('i.position', 'ASC')
      ->addOrderBy('i.uuid', 'ASC')
      ->getQuery()
      ->getResult();
  }

  public function getMediaPage(string $rootId, ?string $afterId, int $limit): array {
    $qb = $this->createQueryBuilder('i')
      ->select('i.uuid AS uuid', 'IDENTITY(i.resource) AS resourceId')
      ->where('IDENTITY(i.root) = :rootId')
      ->andWhere('i.resource IS NOT NULL')
      ->setParameter('rootId', $rootId)
      ->orderBy('i.uuid', 'ASC')
      ->setMaxResults($limit);

    if ($afterId !== null) {
      $qb->andWhere('i.uuid > :afterId')
        ->setParameter('afterId', $afterId);
    }

    $rows = $qb->getQuery()->getArrayResult();

    return array_values(array_map(
      static fn (array $row): array => ['uuid' => (string) $row['uuid'], 'resourceId' => (string) $row['resourceId']],
      $rows,
    ));
  }

  public function getCollectionItemsByCursor(string $collectionId, int $limit, ?string $cursor = null, ?Audience $audience = null): Paginator {
    $qb = $this->createQueryBuilder('i')
      ->addSelect('r')
      ->join('i.resource', 'r')
      ->where('IDENTITY(i.root) = :collectionId')
      ->setParameter('collectionId', $collectionId)
      ->orderBy('i.addedAt', 'DESC')
      ->addOrderBy('i.uuid', 'DESC')
      ->setMaxResults($limit + 1);

    $this->admit($qb, $audience);

    if ($cursor) {
      $this->applyCursorPagination($qb, $cursor, 'addedAt', 'desc', 'uuid', 'i');
    }

    return new Paginator($qb->getQuery(), false);
  }

  public function countCollectionItems(string $collectionId, ?Audience $audience = null): int {
    $qb = $this->createQueryBuilder('i')
      ->select('COUNT(i.uuid)')
      ->leftJoin('i.resource', 'r')
      ->where('IDENTITY(i.root) = :collectionId')
      ->andWhere('i.resource IS NOT NULL')
      ->setParameter('collectionId', $collectionId);

    $this->admit($qb, $audience);

    return (int) $qb->getQuery()->getSingleScalarResult();
  }

  public function countByCollectionId(string $collectionId): int {
    return $this->countCollectionItems($collectionId);
  }

  public function existsByCollectionId(string $collectionId): bool {
    $result = $this->createQueryBuilder('i')
      ->select('1')
      ->where('IDENTITY(i.root) = :collectionId')
      ->andWhere('i.resource IS NOT NULL')
      ->setParameter('collectionId', $collectionId)
      ->setMaxResults(1)
      ->getQuery()
      ->getOneOrNullResult();

    return (bool) $result;
  }

  public function countByCollectionIds(array $collectionIds, ?Audience $audience = null): array {
    if (empty($collectionIds)) {
      return [];
    }

    $qb = $this->createQueryBuilder('i')
      ->select('IDENTITY(i.root) AS collectionId, COUNT(i.uuid) AS itemCount')
      ->leftJoin('i.resource', 'r')
      ->where('IDENTITY(i.root) IN (:collectionIds)')
      ->andWhere('i.resource IS NOT NULL')
      ->setParameter('collectionIds', $collectionIds)
      ->groupBy('i.root');

    $this->excludeDeletedOwners($qb);
    $this->admit($qb, $audience);

    $results = $qb->getQuery()->getResult();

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

    $results = $this->createQueryBuilder('i')
      ->select('IDENTITY(i.resource) AS imageId, IDENTITY(i.root) AS collectionId')
      ->join('i.root', 'root')
      ->where('IDENTITY(i.resource) IN (:imageIds)')
      ->andWhere('root.type = :rootType')
      ->setParameter('imageIds', $imageIds)
      ->setParameter('rootType', FeedType::Collection)
      ->getQuery()
      ->getResult();

    $map = [];
    foreach ($results as $row) {
      $map[(string) $row['imageId']][] = (string) $row['collectionId'];
    }

    return $map;
  }

  public function getCollectionIdsAddedBy(string $imageId, string $userId): array {
    $collectionIds = $this->createQueryBuilder('i')
      ->select('IDENTITY(i.root)')
      ->join('i.root', 'root')
      ->where('IDENTITY(i.resource) = :imageId')
      ->andWhere('IDENTITY(i.addedBy) = :userId')
      ->andWhere('root.type = :rootType')
      ->setParameter('imageId', $imageId)
      ->setParameter('userId', $userId)
      ->setParameter('rootType', FeedType::Collection)
      ->getQuery()
      ->getSingleColumnResult();

    return array_values(array_map(static fn (mixed $id): string => (string) $id, $collectionIds));
  }

  public function getCollectionsByImageIds(array $imageIds): array {
    $collectionIdsByImage = $this->getCollectionIdsByImageIds($imageIds);

    if ($collectionIdsByImage === []) {
      return [];
    }

    $collections = $this->getEntityManager()
      ->createQueryBuilder()
      ->select('c')
      ->from(CollectionView::class, 'c')
      ->where('c.uuid IN (:collectionIds)')
      ->setParameter('collectionIds', array_values(array_unique(array_merge(...array_values($collectionIdsByImage)))))
      ->getQuery()
      ->getResult();

    $collectionsById = [];
    foreach ($collections as $collection) {
      $collectionsById[$collection->getUuid()] = $collection;
    }

    $map = [];
    foreach ($collectionIdsByImage as $imageId => $collectionIds) {
      foreach ($collectionIds as $collectionId) {
        if (isset($collectionsById[$collectionId])) {
          $map[$imageId][] = $collectionsById[$collectionId];
        }
      }
    }

    return $map;
  }

  public function getFirstImageIdsByCollectionIds(array $collectionIds, int $limit = 5): array {
    if (empty($collectionIds)) {
      return [];
    }

    $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
      'SELECT collection, media FROM (
          SELECT i.root_id AS collection, i.resource_id AS media,
            ROW_NUMBER() OVER (PARTITION BY i.root_id ORDER BY i.position, i.uuid) AS place
          FROM item i CROSS JOIN resource r ON r.uuid = i.resource_id AND r.user_id = i.added_by
          WHERE i.root_id IN (?) AND r.type = ?
        ) WHERE place <= ? ORDER BY collection, place',
      [$collectionIds, ResourceType::Image->value, $limit],
      [ArrayParameterType::STRING, ParameterType::STRING, ParameterType::INTEGER],
    );

    $grouped = [];
    foreach ($rows as $row) {
      $grouped[(string) $row['collection']][] = (string) $row['media'];
    }

    return $grouped;
  }

  public function getOwnedImageFiles(string $collectionId): iterable {
    $rows = $this->createQueryBuilder('i')
      ->select('img.attributes.fileName AS fileName', 'img.metadata.size AS size')
      ->join('i.root', 'root')
      ->join('i.resource', 'ir')
      ->join(CollectionView::class, 'c', 'WITH', 'c.uuid = root.uuid')
      ->join('c.resource', 'cr')
      ->join(ImageView::class, 'img', 'WITH', 'img.uuid = ir.uuid')
      ->where('root.uuid = :collectionId')
      ->andWhere('ir.user = cr.user')
      ->setParameter('collectionId', $collectionId)
      ->orderBy('i.position', 'ASC')
      ->getQuery()
      ->toIterable();

    foreach ($rows as $row) {
      yield $row;
    }
  }

  /**
   * @return list<Item>
   */
  public function getFeedPage(Feed $feed, FeedItemFilter $filter, int $limit, ?ItemCursor $cursor = null): array {
    $field = $this->orderField($feed);
    $qb = $this->feedQuery($feed, $filter)
      ->addSelect('r')
      ->addSelect('g')
      ->orderBy('i.' . $field, 'DESC')
      ->addOrderBy('i.uuid', 'DESC')
      ->setMaxResults($limit + 1);

    if ($cursor !== null) {
      $this->applyFeedCursor($qb, $field, $cursor);
    }

    return $qb->getQuery()->getResult();
  }

  public function countFeed(Feed $feed, FeedItemFilter $filter): int {
    return (int) $this->feedQuery($feed, $filter)
      ->select('COUNT(i.uuid)')
      ->getQuery()
      ->getSingleScalarResult();
  }

  public function countByFeedIds(array $feedIds, ?Audience $audience = null): array {
    if ($feedIds === []) {
      return [];
    }

    $qb = $this->createQueryBuilder('i')
      ->select('IDENTITY(i.feed) AS feedId, COUNT(i.uuid) AS itemCount')
      ->leftJoin('i.resource', 'r')
      ->where('IDENTITY(i.feed) IN (:feedIds)')
      ->setParameter('feedIds', $feedIds)
      ->groupBy('i.feed');

    $this->excludeDeletedOwners($qb);
    $this->admit($qb, $audience);

    $results = $qb->getQuery()->getResult();

    $counts = [];
    foreach ($results as $row) {
      $counts[(string) $row['feedId']] = (int) $row['itemCount'];
    }

    return $counts;
  }

  private function feedQuery(Feed $feed, FeedItemFilter $filter): QueryBuilder {
    $qb = $this->createQueryBuilder('i')
      ->leftJoin('i.resource', 'r')
      ->leftJoin('i.group', 'g')
      ->where('IDENTITY(i.feed) = :feedId')
      ->setParameter('feedId', $feed->getUuid());

    $this->excludeDeletedOwners($qb);
    $this->admit($qb, $filter->audience);

    if ($filter->types !== []) {
      $qb->andWhere('r.type IN (:types)')
        ->setParameter('types', $filter->types);
    }

    if ($filter->searchTerm !== null && $filter->searchTerm !== '') {
      $qb->leftJoin(ImageView::class, 'img', 'WITH', 'img.uuid = r.uuid')
        ->leftJoin(CollectionView::class, 'col', 'WITH', 'col.uuid = r.uuid');
      $this->applySearch($qb, $filter->searchTerm, $filter->searchBy, 'u', 'img.attributes.description', 'col.name', 'col.description');
    }

    return $qb;
  }

  private function excludeDeletedOwners(QueryBuilder $qb): void {
    $qb->leftJoin('r.user', 'u')
      ->andWhere('(r.user IS NULL OR u.status != :ownerStatus)')
      ->setParameter('ownerStatus', UserStatus::Deleted);
  }

  private function admit(QueryBuilder $qb, ?Audience $audience): void {
    if ($audience === null) {
      return;
    }

    $admitted = ['i.resource IS NULL', 'IDENTITY(i.addedBy) = IDENTITY(r.user)'];

    if ($audience->viewerId !== null) {
      $admitted[] = 'IDENTITY(r.user) = :viewerId';
      $admitted[] = sprintf(
        'EXISTS (SELECT owned.uuid FROM %s owned WHERE owned.uuid = IDENTITY(i.root) AND IDENTITY(owned.user) = :viewerId)',
        ResourceView::class,
      );
      $qb->setParameter('viewerId', $audience->viewerId);
    }

    if ($audience->explore) {
      $admitted[] = $this->listed('r');
    }

    $qb->andWhere($qb->expr()->orX(...$admitted));
  }

  private function applyFeedCursor(QueryBuilder $qb, string $field, ItemCursor $cursor): void {
    $key = is_string($cursor->key)
      ? new DateTimeImmutable($cursor->key, new DateTimeZone('UTC'))
      : sprintf('%.17g', $cursor->key);
    $expr = $qb->expr();

    $qb->andWhere($expr->orX(
      $expr->lt('i.' . $field, ':cursorKey'),
      $expr->andX(
        $expr->eq('i.' . $field, ':cursorKey'),
        $expr->lt('i.uuid', ':cursorId'),
      ),
    ))
      ->setParameter('cursorKey', $key)
      ->setParameter('cursorId', $cursor->id);
  }

  private function orderField(Feed $feed): string {
    if ($feed->rootFeed()->getType() === FeedType::Explore) {
      return 'addedAt';
    }

    return 'position';
  }
}
