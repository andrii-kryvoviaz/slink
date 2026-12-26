<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Override;
use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Media\Domain\Enum\Sort;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Domain\ValueObject\SortCursor;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;
use Slink\Shared\Infrastructure\Search\Search;
use Slink\Tag\Infrastructure\ReadModel\Repository\TagFilter;
use Slink\User\Domain\Enum\UserStatus;

final class ImageRepository extends AbstractRepository implements ImageRepositoryInterface {
  use Search;
  use TagFilter;

  static protected function entityClass(): string {
    return MediaView::class;
  }

  /**
   * @param ImageListFilter $imageListFilter
   * @return Paginator<MediaView>
   */
  #[Override]
  public function geImageList(ImageListFilter $imageListFilter): Paginator {
    $qb = $this->buildImageListQuery($imageListFilter);

    if ($limit = $imageListFilter->getLimit()) {
      $qb->setMaxResults($limit + 1);

      $cursor = SortCursor::fromEncodedString($imageListFilter->getCursor() ?? '');

      if ($cursor !== null) {
        $this->applyCursor($qb, $imageListFilter->getOrderBy(), $imageListFilter->getOrder() ?? 'desc', $cursor);
      }
    }

    return new Paginator($qb);
  }

  #[Override]
  public function countImageList(ImageListFilter $imageListFilter): int {
    $qb = $this->buildImageListQuery($imageListFilter);
    $qb->select('COUNT(DISTINCT image.uuid)');

    return (int) $qb->getQuery()->getSingleScalarResult();
  }

  private function buildImageListQuery(ImageListFilter $imageListFilter): QueryBuilder {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(MediaView::class, 'image')
      ->select('image')
      ->join('image.resource', 'resource')
      ->addSelect('resource')
      ->leftJoin('resource.user', 'user')
      ->addSelect('user')
      ->andWhere('(resource.user IS NULL OR user.status != :ownerStatus)')
      ->setParameter('ownerStatus', UserStatus::Deleted);

    if ($userId = $imageListFilter->getUserId()) {
      $qb->andWhere('resource.user = :user')
        ->setParameter('user', $userId);
    }

    if ($uuids = $imageListFilter->getUuids()) {
      $qb->andWhere('image.uuid IN (:uuids)')
        ->setParameter('uuids', $uuids);
    }

    if ($searchTerm = $imageListFilter->getSearchTerm()) {
      $this->applySearch($qb, $searchTerm, $imageListFilter->getSearchBy(), 'user', 'image.attributes.description');
    }

    $tagFilterData = $imageListFilter->getTagFilterData();
    if ($tagFilterData) {
      $this->applyTagFilter($qb, 'resource', $tagFilterData);
    }

    $qb->orderBy($this->path($imageListFilter->getOrderBy()), $imageListFilter->getOrder());
    $qb->addOrderBy('image.uuid', $imageListFilter->getOrder());

    return $qb;
  }

  /**
   * @throws NotFoundException
   * @throws NonUniqueResultException
   */
  public function oneById(string $id, ?string $extension = null): MediaView {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(MediaView::class, 'image')
      ->select('
        image'
      )
      ->where('image.uuid = :id')
      ->setParameter('id', $id);

    return $this->oneOrException($qb);
  }

  /**
   * @param string $sha1Hash
   * @param ID|null $userId
   * @return MediaView|null
   */
  public function findBySha1Hash(string $sha1Hash, ?ID $userId = null): ?MediaView {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(MediaView::class, 'image')
      ->select('image')
      ->where('image.metadata.sha1Hash = :sha1Hash')
      ->setParameter('sha1Hash', $sha1Hash);

    if ($userId !== null) {
      $qb->join('image.resource', 'resource')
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
  public function findImagesWithoutSha1Hash(): array {
    return $this->createQueryBuilder('image')
      ->where('image.metadata.sha1Hash IS NULL')
      ->getQuery()
      ->getResult();
  }

  private function applyCursor(QueryBuilder $qb, Sort $sort, string $order, SortCursor $cursor): void {
    $path = $this->path($sort);
    $desc = strtolower($order) === 'desc';
    $after = $desc ? '<' : '>';
    $expr = $qb->expr();

    if ($cursor->key === null) {
      if ($desc) {
        $qb->andWhere("{$path} IS NULL AND image.uuid < :cursorId");
      } else {
        $qb->andWhere($expr->orX("{$path} IS NULL AND image.uuid > :cursorId", "{$path} IS NOT NULL"));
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
      "({$path} = :cursorKey AND image.uuid {$after} :cursorId)",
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
      Sort::Updated => 'image.attributes.updatedAt',
      Sort::Views => 'resource.views',
      Sort::Name => 'image.attributes.fileName',
    };
  }

  #[Override]
  public function findByIds(array $ids): array {
    if ($ids === []) {
      return [];
    }

    return $this->createQueryBuilder('image')
      ->where('image.uuid IN (:ids)')
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getResult();
  }
}