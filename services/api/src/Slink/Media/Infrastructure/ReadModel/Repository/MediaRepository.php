<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Slink\Feed\Infrastructure\ReadModel\Repository\Present;
use Slink\Media\Domain\Enum\License;
use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Enum\Sort;
use Slink\Media\Domain\Filter\MediaListFilter;
use Slink\Media\Domain\Repository\MediaRepositoryInterface;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Domain\ValueObject\SortCursor;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;
use Slink\Shared\Infrastructure\Search\Search;
use Slink\Tag\Infrastructure\ReadModel\Repository\TagFilter;

final class MediaRepository extends AbstractRepository implements MediaRepositoryInterface {
  use Present;
  use Search;
  use TagFilter;

  static protected function entityClass(): string {
    return MediaView::class;
  }

  public function add(MediaView $media): void {
    $this->getEntityManager()->persist($media);
  }

  public function remove(MediaView $media): void {
    $this->getEntityManager()->remove($media);
  }

  public function flush(): void {
    $this->getEntityManager()->wrapInTransaction(static fn (): null => null);
  }

  public function findByUserId(ID $userId): array {
    return $this->loadingQuery()
      ->andWhere('resource.user = :userId')
      ->setParameter('userId', $userId->toString())
      ->orderBy('resource.createdAt', 'DESC')
      ->getQuery()
      ->getResult();
  }

  public function oneById(string $id): MediaView {
    $media = $this->loadingQuery()
      ->andWhere('media.uuid = :id')
      ->setParameter('id', $id)
      ->getQuery()
      ->getOneOrNullResult();

    if ($media === null) {
      throw new NotFoundException();
    }

    return $media;
  }

  public function loaded(string $id): MediaView {
    $media = $this->find($id);

    if (!$media instanceof MediaView) {
      throw new NotFoundException();
    }

    return $media;
  }

  public function findByIds(array $ids): array {
    if ($ids === []) {
      return [];
    }

    return $this->loadingQuery()
      ->andWhere('media.uuid IN (:ids)')
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getResult();
  }

  /**
   * @param string $sha1Hash
   * @param ID|null $userId
   * @return MediaView|null
   */
  public function findBySha1Hash(string $sha1Hash, ?ID $userId = null): ?MediaView {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(MediaView::class, 'media')
      ->select('media')
      ->where('media.metadata.sha1Hash = :sha1Hash')
      ->setParameter('sha1Hash', $sha1Hash);

    if ($userId !== null) {
      $qb->join('media.resource', 'resource')
        ->andWhere('resource.user = :userId')
        ->setParameter('userId', $userId->toString());
    }

    $qb->setMaxResults(1);

    $result = $qb->getQuery()->getOneOrNullResult();
    return $result instanceof MediaView ? $result : null;
  }

  /**
   * @return MediaView[]
   */
  public function findWithoutSha1Hash(): array {
    return $this->createQueryBuilder('media')
      ->where('media.metadata.sha1Hash IS NULL')
      ->getQuery()
      ->getResult();
  }

  /**
   * @param MediaListFilter $filter
   * @return Paginator<MediaView>
   */
  public function findByFilter(MediaListFilter $filter): Paginator {
    $qb = $this->listQuery($filter);

    if ($limit = $filter->getLimit()) {
      $qb->setMaxResults($limit + 1);

      $cursor = SortCursor::fromEncodedString($filter->getCursor() ?? '');

      if ($cursor !== null) {
        $this->applyCursor($qb, $filter->getOrderBy(), $filter->getOrder() ?? 'desc', $cursor);
      }
    }

    return new Paginator($qb);
  }

  public function countByFilter(MediaListFilter $filter): int {
    $qb = $this->listQuery($filter);
    $qb->select('COUNT(DISTINCT media.uuid)');

    return (int) $qb->getQuery()->getSingleScalarResult();
  }

  public function replaceLicense(ID $userId, License $license): void {
    $this->createQueryBuilder('media')
      ->update()
      ->set('media.license', ':license')
      ->where(\sprintf('media.uuid IN (SELECT resource.uuid FROM %s resource WHERE resource.user = :userId)', ResourceView::class))
      ->setParameter('license', $license->value)
      ->setParameter('userId', $userId->toString())
      ->getQuery()
      ->execute();
  }

  public function updatePoster(ID $id, Poster $poster): void {
    $updated = $this->getEntityManager()->getConnection()->executeStatement(
      "UPDATE media SET kind = json_set(kind, '$.poster', ?) WHERE uuid = ? AND json_extract(kind, '$.poster') NOT IN (?, ?)",
      [$poster->value, $id->toString(), $poster->value, Poster::Ready->value],
    );

    if ($updated === 0) {
      throw new NotFoundException();
    }
  }

  private function loadingQuery(): QueryBuilder {
    return $this->getEntityManager()
      ->createQueryBuilder()
      ->from(MediaView::class, 'media')
      ->select('media', 'resource', 'user', 'tag')
      ->join('media.resource', 'resource')
      ->leftJoin('resource.user', 'user')
      ->leftJoin('resource.tags', 'tag');
  }

  private function listQuery(MediaListFilter $filter): QueryBuilder {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(MediaView::class, 'media')
      ->select('media')
      ->join('media.resource', 'resource')
      ->addSelect('resource')
      ->leftJoin('resource.user', 'user')
      ->addSelect('user')
      ->andWhere($this->present('user'));

    if ($userId = $filter->getUserId()) {
      $qb->andWhere('resource.user = :user')
        ->setParameter('user', $userId);
    }

    if ($searchTerm = $filter->getSearchTerm()) {
      $this->applySearch($qb, $searchTerm, $filter->getSearchBy(), 'user', 'media.attributes.description');
    }

    $tagFilterData = $filter->getTagFilterData();
    if ($tagFilterData) {
      $this->applyTagFilter($qb, 'resource', $tagFilterData);
    }

    $qb->orderBy($this->path($filter->getOrderBy()), $filter->getOrder());
    $qb->addOrderBy('media.uuid', $filter->getOrder());

    return $qb;
  }

  private function applyCursor(QueryBuilder $qb, Sort $sort, string $order, SortCursor $cursor): void {
    $path = $this->path($sort);
    $desc = strtolower($order) === 'desc';
    $after = $desc ? '<' : '>';
    $expr = $qb->expr();

    if ($cursor->key === null) {
      if ($desc) {
        $qb->andWhere("{$path} IS NULL AND media.uuid < :cursorId");
      } else {
        $qb->andWhere($expr->orX("{$path} IS NULL AND media.uuid > :cursorId", "{$path} IS NOT NULL"));
      }

      $qb->setParameter('cursorId', $cursor->id);

      return;
    }

    $key = $sort->bound($cursor->key);

    if ($key === null) {
      return;
    }

    $conditions = [
      "{$path} {$after} :cursorKey",
      "({$path} = :cursorKey AND media.uuid {$after} :cursorId)",
    ];

    if ($desc) {
      $conditions[] = "{$path} IS NULL";
    }

    $qb->andWhere($expr->orX(...$conditions))
      ->setParameter('cursorKey', $key)
      ->setParameter('cursorId', $cursor->id);
  }

  private function path(Sort $sort): string {
    return match ($sort) {
      Sort::Created => 'resource.createdAt',
      Sort::Updated => 'media.attributes.updatedAt',
      Sort::Views => 'resource.views',
      Sort::Name => 'media.attributes.fileName',
    };
  }
}
