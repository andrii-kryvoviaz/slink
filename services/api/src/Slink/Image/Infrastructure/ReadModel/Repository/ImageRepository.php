<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use Slink\Shared\Domain\Exception\NotFoundException;
use Slink\Tag\Infrastructure\ReadModel\View\TagView;
use Slink\Image\Domain\Filter\ImageListFilter;
use Slink\Image\Domain\Repository\ImageRepositoryInterface;
use Slink\Image\Infrastructure\ReadModel\View\ImageView;
use Slink\Resource\Domain\Service\VisibilityInterface;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Pagination\CursorPaginationTrait;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;
use Slink\User\Domain\Enum\UserStatus;

final class ImageRepository extends AbstractRepository implements ImageRepositoryInterface {
  use CursorPaginationTrait;

  static protected function entityClass(): string {
    return ImageView::class;
  }

  public function __construct(
    ManagerRegistry $registry,
    private readonly VisibilityInterface $visibility,
  ) {
    parent::__construct($registry);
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
        [$alias, $field] = $this->sortField($imageListFilter->getOrderBy() ?? 'attributes.createdAt');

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
      $listed = $this->visibility->listed('resource');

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
      $searchBy = $imageListFilter->getSearchBy();

      if ($searchBy === 'user') {
        $qb->andWhere('LOWER(user.username) LIKE LOWER(:searchTerm) OR LOWER(user.displayName) LIKE LOWER(:searchTerm)')
          ->setParameter('searchTerm', '%' . $searchTerm . '%');
      } elseif ($searchBy === 'description') {
        $qb->andWhere('LOWER(image.attributes.description) LIKE LOWER(:searchTerm)')
          ->setParameter('searchTerm', '%' . $searchTerm . '%');
      } elseif ($searchBy === 'hashtag') {
        $hashtagTerm = ltrim($searchTerm, '#');
        $qb->andWhere('LOWER(image.attributes.description) LIKE LOWER(:hashtagTerm)')
          ->setParameter('hashtagTerm', '%#' . $hashtagTerm . '%');
      } else {
        $qb->andWhere(
          'LOWER(user.username) LIKE LOWER(:searchTerm) OR LOWER(user.displayName) LIKE LOWER(:searchTerm) OR LOWER(image.attributes.description) LIKE LOWER(:searchTerm)'
        )->setParameter('searchTerm', '%' . $searchTerm . '%');
      }
    }

    $tagFilterData = $imageListFilter->getTagFilterData();
    if (!$tagFilterData || !$tagFilterData->hasTagFilters()) {
    } elseif ($tagFilterData->requireAllTags()) {
      foreach ($tagFilterData->getTagPaths() as $index => $tagPath) {
        $qb->andWhere(
          $qb->expr()->exists(
            $this->getEntityManager()->createQueryBuilder()
              ->select('1')
              ->from(TagView::class, "subTag{$index}")
              ->where("subTag{$index}.path = :tagPath{$index} OR subTag{$index}.path LIKE :tagPathLike{$index}")
              ->andWhere("subTag{$index} MEMBER OF image.tags")
              ->getDQL()
          )
        )
        ->setParameter("tagPath{$index}", $tagPath)
        ->setParameter("tagPathLike{$index}", $tagPath . '/%');
      }
    } else {
      $qb->join('image.tags', 'tags');
      $pathConditions = [];
      foreach ($tagFilterData->getTagPaths() as $index => $tagPath) {
        $pathConditions[] = "tags.path = :tagPath{$index} OR tags.path LIKE :tagPathLike{$index}";
        $qb->setParameter("tagPath{$index}", $tagPath)
           ->setParameter("tagPathLike{$index}", $tagPath . '/%');
      }
      $qb->andWhere('(' . implode(' OR ', $pathConditions) . ')');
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
      ->where('image.uuid IN (:ids)')
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getResult();
  }
}