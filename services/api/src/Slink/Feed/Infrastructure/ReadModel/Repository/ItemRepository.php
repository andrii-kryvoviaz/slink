<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\Query;
use Doctrine\DBAL\Types\Types;
use Doctrine\DBAL\Connection;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Psr\EventDispatcher\EventDispatcherInterface;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Enum\Side;
use Slink\Feed\Domain\Event\CollectionsWereChanged;
use Slink\Feed\Domain\Feed;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ItemRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Feed\Domain\ValueObject\FeedItemFilter;
use Slink\Feed\Domain\ValueObject\ItemCursor;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;
use Slink\Shared\Infrastructure\Search\Search;
use Slink\User\Infrastructure\ReadModel\View\UserView;

final class ItemRepository extends AbstractRepository implements ItemRepositoryInterface {
  use Seen;
  use Search;

  public function __construct(
    ManagerRegistry $registry,
    private readonly EventDispatcherInterface $events,
  ) {
    parent::__construct($registry);
  }

  static protected function entityClass(): string {
    return Item::class;
  }

  public function add(Item $item): void {
    $this->getEntityManager()->persist($item);
  }

  public function remove(Item $item): void {
    $this->getEntityManager()->remove($item);
  }

  public function replace(array $removed, array $added): void {
    $this->getEntityManager()->getConnection()->transactional(function (Connection $connection) use ($removed, $added): void {
      $connection->executeStatement(
        'DELETE FROM item WHERE uuid IN (SELECT value FROM json_each(?))',
        [array_map(static fn (Item $item): string => $item->getUuid(), $removed)],
        [Types::JSON],
      );
      $this->insert($connection, $added);
      $this->events->dispatch(new CollectionsWereChanged(array_values(array_unique(array_map(
        static fn (Item $item): string => $item->getRoot()->getUuid(),
        [...$removed, ...$added],
      )))));
    });
  }

  /**
   * @param list<Item> $items
   */
  private function insert(Connection $connection, array $items): void {
    $metadata = $this->getClassMetadata();
    $columns = [
      ...$metadata->getColumnNames(),
      ...array_map($metadata->getSingleAssociationJoinColumnName(...), $metadata->getAssociationNames()),
    ];

    $connection->executeStatement(
      sprintf(
        'INSERT INTO item (%s) SELECT %s FROM json_each(?)',
        implode(', ', $columns),
        implode(', ', array_map(static fn (string $column): string => "value ->> '{$column}'", $columns)),
      ),
      [array_map(fn (Item $item): array => $this->row($connection, $item), $items)],
      [Types::JSON],
    );
  }

  /**
   * @return array<string, mixed>
   */
  private function row(Connection $connection, Item $item): array {
    $metadata = $this->getClassMetadata();
    $row = [];

    foreach ($metadata->getFieldNames() as $field) {
      $row[$metadata->getColumnName($field)] = $connection->convertToDatabaseValue(
        $metadata->getFieldValue($item, $field),
        (string) $metadata->getTypeOfField($field),
      );
    }

    foreach ($metadata->getAssociationNames() as $association) {
      /** @var Feed|ResourceView|UserView|null $related */
      $related = $metadata->getFieldValue($item, $association);
      $row[$metadata->getSingleAssociationJoinColumnName($association)] = $related?->getUuid();
    }

    return $row;
  }

  public function withdraw(ID $resourceId): bool {
    $withdrawn = $this->getEntityManager()->getConnection()->executeStatement(
      'DELETE FROM item WHERE resource_id = ? AND root_id IN (SELECT uuid FROM feed WHERE type = ?)',
      [$resourceId->toString(), FeedType::Explore->value],
    );

    return (int) $withdrawn > 0;
  }

  public function shows(Feed $feed, string $resourceId, Audience $audience): bool {
    $qb = $this->createQueryBuilder('i')
      ->select('COUNT(i.uuid)')
      ->join('i.resource', 'r')
      ->where('IDENTITY(i.feed) = :feedId OR IDENTITY(i.root) = :feedId')
      ->andWhere('r.uuid = :resourceId')
      ->setParameter('feedId', $feed->getUuid())
      ->setParameter('resourceId', $resourceId);

    $this->excludeDeletedOwners($qb);
    $this->admit($qb, $audience);

    return (int) $qb->getQuery()->getSingleScalarResult() > 0;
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

  public function findInCollections(array $resourceIds): array {
    if ($resourceIds === []) {
      return [];
    }

    $items = $this->createQueryBuilder('i')
      ->addSelect('root')
      ->join('i.root', 'root')
      ->where('IDENTITY(i.resource) IN (:resourceIds)')
      ->andWhere('root.type = :type')
      ->setParameter('resourceIds', $resourceIds)
      ->setParameter('type', FeedType::Collection)
      ->getQuery()
      ->setHint(Query::HINT_READ_ONLY, true)
      ->getResult();
    $map = [];

    foreach ($items as $item) {
      $map[$item->getResourceId()][$item->getRoot()->getUuid()] = $item;
    }

    return $map;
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

  public function findMembers(string $feedId, array $itemIds): array {
    return $this->createQueryBuilder('i')
      ->where('IDENTITY(i.feed) = :feedId')
      ->andWhere('i.uuid IN (:itemIds)')
      ->andWhere('i.resource IS NOT NULL')
      ->setParameter('feedId', $feedId)
      ->setParameter('itemIds', $itemIds)
      ->orderBy('i.position', 'DESC')
      ->addOrderBy('i.uuid', 'DESC')
      ->getQuery()
      ->getResult();
  }

  public function findByGroup(string $groupId): ?Item {
    return $this->createQueryBuilder('i')
      ->where('IDENTITY(i.group) = :groupId')
      ->setParameter('groupId', $groupId)
      ->getQuery()
      ->getOneOrNullResult();
  }

  public function findNeighbour(Item $anchor, Item $moved, Side $side): ?Item {
    $comparison = '<';
    $order = 'DESC';

    if ($side === Side::Before) {
      $comparison = '>';
      $order = 'ASC';
    }

    return $this->createQueryBuilder('i')
      ->join(Item::class, 'anchor', 'WITH', 'anchor.uuid = :anchorId AND anchor.root = i.root')
      ->where("i.position {$comparison} anchor.position OR (i.position = anchor.position AND i.uuid {$comparison} anchor.uuid)")
      ->andWhere('i.uuid != :movedId')
      ->setParameter('anchorId', $anchor->getUuid())
      ->setParameter('movedId', $moved->getUuid())
      ->orderBy('i.position', $order)
      ->addOrderBy('i.uuid', $order)
      ->setMaxResults(1)
      ->getQuery()
      ->getOneOrNullResult();
  }

  public function reassign(string $feedId, string $targetId, ?array $itemIds = null): int {
    $qb = $this->createQueryBuilder('i')
      ->update()
      ->set('i.feed', ':targetId')
      ->where('i.feed = :feedId')
      ->setParameter('targetId', $targetId)
      ->setParameter('feedId', $feedId);

    if ($itemIds !== null) {
      $qb->andWhere('i.uuid IN (:itemIds)')
        ->setParameter('itemIds', $itemIds);
    }

    return (int) $qb->getQuery()->execute();
  }

  public function renumber(Item $anchor, Item $moved): void {
    $this->getEntityManager()->getConnection()->executeStatement(
      'UPDATE item SET position = ranked.place
        FROM (SELECT uuid, ROW_NUMBER() OVER (ORDER BY position, uuid) AS place FROM item WHERE root_id = ?) AS ranked
        WHERE item.uuid = ranked.uuid',
      [$anchor->getRoot()->getUuid()],
    );

    $this->getEntityManager()->refresh($anchor);
    $this->getEntityManager()->refresh($moved);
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
    return $this->countBy($this->createQueryBuilder('i'), 'feed', $feedIds, $audience);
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
      $qb->leftJoin(MediaView::class, 'img', 'WITH', 'img.uuid = r.uuid')
        ->leftJoin(CollectionView::class, 'col', 'WITH', 'col.uuid = r.uuid');
      $this->applySearch($qb, $filter->searchTerm, $filter->searchBy, 'u', 'img.attributes.description', 'col.name', 'col.description');
    }

    return $qb;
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
