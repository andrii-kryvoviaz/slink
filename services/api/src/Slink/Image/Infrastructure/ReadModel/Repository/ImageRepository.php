<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Override;
use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Feed\Infrastructure\ReadModel\Repository\Listed;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Shared\Domain\ValueObject\Cursor;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Domain\ValueObject\SortCursor;
use Slink\Shared\Infrastructure\Pagination\CursorPaginationTrait;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;
use Slink\Shared\Infrastructure\Search\Search;
use Slink\Tag\Infrastructure\ReadModel\Repository\TagFilter;
use Slink\User\Domain\Enum\UserStatus;

final class ImageRepository extends AbstractRepository implements ImageRepositoryInterface {
  use CursorPaginationTrait;
  use Listed;
  use Search;
  use TagFilter;

  static protected function entityClass(): string {
    return ImageView::class;
  }

  /**
   * @param ImageView $image
   * @return void
   */
  public function add(ImageView $image): void {
    $this->getEntityManager()->persist($image);
  }

  /**
   * @param ImageListFilter $imageListFilter
   * @return Paginator<ImageView>
   */
  #[Override]
  public function geImageList(ImageListFilter $imageListFilter): Paginator {
    $qb = $this->buildImageListQuery($imageListFilter);

    if ($limit = $imageListFilter->getLimit()) {
      $qb->setMaxResults($limit + 1);

      if ($cursor = $imageListFilter->getCursor()) {
        $orderBy = $imageListFilter->getOrderBy() ?? 'attributes.createdAt';
        $sortCursor = SortCursor::fromEncodedString($cursor);

        if ($sortCursor !== null && $orderBy !== 'attributes.createdAt') {
          $this->applySortCursor(
            $qb,
            $this->sortPath($orderBy),
            $imageListFilter->getOrder() ?? 'desc',
            $sortCursor,
            $orderBy === 'attributes.updatedAt',
          );
        } else {
          [$alias, $field] = $this->sortField($orderBy);

          $this->applyCursorPagination(
            $qb,
            $cursor,
            $field,
            $imageListFilter->getOrder() ?? 'desc',
            'uuid',
            $alias
          );
        }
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

  #[Override]
  public function existsByFilter(ImageListFilter $imageListFilter): bool {
    $qb = $this->buildImageListQuery($imageListFilter);
    $qb->select('1')
      ->setMaxResults(1);

    return (bool) $qb->getQuery()->getOneOrNullResult();
  }

  private function buildImageListQuery(ImageListFilter $imageListFilter): QueryBuilder {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(ImageView::class, 'image')
      ->select('image')
      ->join('image.resource', 'resource')
      ->addSelect('resource')
      ->leftJoin('resource.user', 'user')
      ->addSelect('user')
      ->leftJoin('image.license', 'license')
      ->addSelect('license')
      ->andWhere('(resource.user IS NULL OR user.status != :ownerStatus)')
      ->setParameter('ownerStatus', UserStatus::Deleted);

    if (($isPublic = $imageListFilter->getIsPublic()) !== null) {
      $listed = $this->listed('resource');

      if ($isPublic) {
        $qb->andWhere($listed);
      } else {
        $qb->andWhere($qb->expr()->not($listed));
      }
    }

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

    [$alias, $field] = $this->sortField($imageListFilter->getOrderBy() ?? 'attributes.createdAt');
    $qb->orderBy($alias . '.' . $field, $imageListFilter->getOrder());
    $qb->addOrderBy('image.uuid', $imageListFilter->getOrder());

    return $qb;
  }

  /**
   * @throws NonUniqueResultException
   * @throws NotFoundException
   */
  public function oneByFileName(string $fileName): ImageView {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(ImageView::class, 'image')
      ->select('
        image'
      )
      ->where('image.attributes.fileName = :fileName')
      ->setParameter('fileName', $fileName);
 
    return $this->oneOrException($qb);
  }

  /**
   * @throws NotFoundException
   * @throws NonUniqueResultException
   */
  public function oneById(string $id, ?string $extension = null): ImageView {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(ImageView::class, 'image')
      ->select('
        image'
      )
      ->where('image.uuid = :id')
      ->setParameter('id', $id);

    return $this->oneOrException($qb);
  }

  /**
   * @param ImageView $image
   * @return void
   */
  public function remove(ImageView $image): void {
    $this->getEntityManager()->remove($image);
  }

  /**
   * @param string $sha1Hash
   * @param ID|null $userId
   * @return ImageView|null
   */
  public function findBySha1Hash(string $sha1Hash, ?ID $userId = null): ?ImageView {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(ImageView::class, 'image')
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
    return $result instanceof ImageView ? $result : null;
  }

  /**
   * @return ImageView[]
   */
  public function findImagesWithoutSha1Hash(): array {
    return $this->createQueryBuilder('image')
      ->where('image.metadata.sha1Hash IS NULL')
      ->getQuery()
      ->getResult();
  }

  public function findByUserId(ID $userId): array {
    return $this->createQueryBuilder('image')
      ->join('image.resource', 'resource')
      ->where('resource.user = :userId')
      ->setParameter('userId', $userId->toString())
      ->orderBy('resource.createdAt', 'DESC')
      ->getQuery()
      ->getResult();
  }

  private function sortPath(string $orderBy): string {
    [$alias, $field] = $this->sortField($orderBy);

    return $alias . '.' . $field;
  }

  private function applySortCursor(QueryBuilder $qb, string $path, string $order, SortCursor $cursor, bool $isDate): void {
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

    $key = $cursor->key;

    if ($isDate) {
      $key = Cursor::dateOf((string) $key);
    }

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

  /**
   * @return array{string, string}
   */
  private function sortField(string $orderBy): array {
    return match ($orderBy) {
      'attributes.createdAt' => ['resource', 'createdAt'],
      'attributes.views' => ['resource', 'views'],
      default => ['image', $orderBy],
    };
  }

  #[Override]
  public function findByIds(array $ids): array {
    if ($ids === []) {
      return [];
    }

    return $this->createQueryBuilder('image')
      ->leftJoin('image.license', 'license')
      ->addSelect('license')
      ->where('image.uuid IN (:ids)')
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getResult();
  }
}