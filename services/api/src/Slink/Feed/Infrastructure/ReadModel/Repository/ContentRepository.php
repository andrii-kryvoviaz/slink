<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\ReadModel\Repository;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Feed\Domain\Enum\FeedType;
use Slink\Feed\Domain\Item;
use Slink\Feed\Domain\Repository\ContentRepositoryInterface;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;

final class ContentRepository extends AbstractRepository implements ContentRepositoryInterface {
  use Seen;

  static protected function entityClass(): string {
    return Item::class;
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

  public function countByCollectionIds(array $collectionIds, ?Audience $audience = null): array {
    return $this->countBy($this->createQueryBuilder('i')->where('i.resource IS NOT NULL'), 'root', $collectionIds, $audience);
  }

  public function getCollectionIdsAddedBy(string $mediaId, string $userId): array {
    $collectionIds = $this->createQueryBuilder('i')
      ->select('IDENTITY(i.root)')
      ->join('i.root', 'root')
      ->join('i.addedBy', 'owner')
      ->where('IDENTITY(i.resource) = :mediaId')
      ->andWhere('IDENTITY(i.addedBy) = :userId')
      ->andWhere('root.type = :rootType')
      ->andWhere($this->present('owner'))
      ->setParameter('mediaId', $mediaId)
      ->setParameter('userId', $userId)
      ->setParameter('rootType', FeedType::Collection)
      ->getQuery()
      ->getSingleColumnResult();

    return array_values(array_map(static fn (mixed $id): string => (string) $id, $collectionIds));
  }

  public function getCollectionIdsHolding(string $mediaId): array {
    return array_values($this->getCollectionIdsByMediaIds([$mediaId])[$mediaId] ?? []);
  }

  public function getCollectionsByMediaIds(array $mediaIds): array {
    $collectionIdsByMedia = $this->getCollectionIdsByMediaIds($mediaIds);

    if ($collectionIdsByMedia === []) {
      return [];
    }

    $collections = $this->getEntityManager()
      ->createQueryBuilder()
      ->select('c')
      ->from(CollectionView::class, 'c')
      ->where('c.uuid IN (:collectionIds)')
      ->setParameter('collectionIds', array_values(array_unique(array_merge(...array_values($collectionIdsByMedia)))))
      ->getQuery()
      ->getResult();

    $collectionsById = [];
    foreach ($collections as $collection) {
      $collectionsById[$collection->getUuid()] = $collection;
    }

    $map = [];
    foreach ($collectionIdsByMedia as $mediaId => $collectionIds) {
      foreach ($collectionIds as $collectionId) {
        if (isset($collectionsById[$collectionId])) {
          $map[$mediaId][] = $collectionsById[$collectionId];
        }
      }
    }

    return $map;
  }

  public function getFirstMediaIdsByCollectionIds(array $collectionIds, int $limit = 5): array {
    if (empty($collectionIds)) {
      return [];
    }

    $rows = $this->getEntityManager()->getConnection()->fetchAllAssociative(
      \sprintf('SELECT collection, media FROM (
          SELECT i.root_id AS collection, i.resource_id AS media,
            ROW_NUMBER() OVER (PARTITION BY i.root_id ORDER BY i.position, i.uuid) AS place
          FROM item i CROSS JOIN resource r ON r.uuid = i.resource_id AND r.user_id = i.added_by
            CROSS JOIN "user" u ON u.uuid = r.user_id AND %s
            CROSS JOIN media m ON m.uuid = r.uuid AND COALESCE(json_extract(m.kind, \'$.poster\'), ?) = ?
          WHERE i.root_id IN (?)
        ) WHERE place <= ? ORDER BY collection, place', $this->present('u')),
      [Poster::Ready->value, Poster::Ready->value, $collectionIds, $limit],
      [ParameterType::STRING, ParameterType::STRING, ArrayParameterType::STRING, ParameterType::INTEGER],
    );

    $grouped = [];
    foreach ($rows as $row) {
      $grouped[(string) $row['collection']][] = (string) $row['media'];
    }

    return $grouped;
  }

  public function getOwnedFiles(string $collectionId): iterable {
    $qb = $this->createQueryBuilder('i')
      ->select('media.attributes.fileName AS fileName', 'media.metadata.size AS size')
      ->join('i.root', 'root')
      ->join('i.resource', 'r')
      ->join(CollectionView::class, 'c', 'WITH', 'c.uuid = root.uuid')
      ->join('c.resource', 'cr')
      ->join(MediaView::class, 'media', 'WITH', 'media.uuid = r.uuid')
      ->where('root.uuid = :collectionId')
      ->andWhere('r.user = cr.user')
      ->setParameter('collectionId', $collectionId)
      ->orderBy('i.position', 'ASC')
      ->addOrderBy('i.uuid', 'ASC');

    $this->excludeDeletedOwners($qb);

    foreach ($qb->getQuery()->toIterable() as $row) {
      yield $row;
    }
  }

  /**
   * @param string[] $mediaIds
   * @return array<string, string[]>
   */
  private function getCollectionIdsByMediaIds(array $mediaIds): array {
    if (empty($mediaIds)) {
      return [];
    }

    $results = $this->createQueryBuilder('i')
      ->select('IDENTITY(i.resource) AS mediaId, IDENTITY(i.root) AS collectionId')
      ->join('i.root', 'root')
      ->where('IDENTITY(i.resource) IN (:mediaIds)')
      ->andWhere('root.type = :rootType')
      ->setParameter('mediaIds', $mediaIds)
      ->setParameter('rootType', FeedType::Collection)
      ->getQuery()
      ->getResult();

    $map = [];
    foreach ($results as $row) {
      $map[(string) $row['mediaId']][] = (string) $row['collectionId'];
    }

    return $map;
  }
}
