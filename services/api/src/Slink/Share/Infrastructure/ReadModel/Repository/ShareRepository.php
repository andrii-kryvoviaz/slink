<?php

declare(strict_types=1);

namespace Slink\Share\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Override;
use Slink\Collection\Infrastructure\ReadModel\View\CollectionView;
use Slink\Media\Infrastructure\ReadModel\View\MediaView;
use Slink\Share\Domain\Enum\ShareExpiryFilter;
use Slink\Share\Domain\Enum\ShareProtectionFilter;
use Slink\Share\Domain\Filter\ShareListFilter;
use Slink\Share\Domain\Repository\ShareRepositoryInterface;
use Slink\Share\Domain\ValueObject\TargetPath;
use Slink\Share\Infrastructure\ReadModel\View\ShareView;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Infrastructure\Pagination\CursorPaginationTrait;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;

final class ShareRepository extends AbstractRepository implements ShareRepositoryInterface {
  use CursorPaginationTrait;

  #[Override]
  protected static function entityClass(): string {
    return ShareView::class;
  }

  #[Override]
  public function add(ShareView $share): void {
    $this->getEntityManager()->persist($share);
  }

  #[Override]
  public function remove(ShareView $share): void {
    $this->getEntityManager()->remove($share);
  }

  #[Override]
  public function findById(string $id): ?ShareView {
    return $this->createQueryBuilder('s')
      ->where('s.uuid = :id')
      ->setParameter('id', $id)
      ->getQuery()
      ->getOneOrNullResult();
  }

  #[Override]
  public function findByTargetPath(TargetPath $targetPath): ?ShareView {
    return $this->createQueryBuilder('s')
      ->where('s.targetUrl IN (:targetUrls)')
      ->setParameter('targetUrls', $this->targetForms($targetPath->toString()))
      ->getQuery()
      ->getOneOrNullResult();
  }

  /**
   * @return list<string>
   */
  private function targetForms(string $path): array {
    if (str_starts_with($path, '/media/')) {
      return [$path, '/image/' . substr($path, strlen('/media/'))];
    }

    if (str_starts_with($path, '/image/')) {
      return [$path, '/media/' . substr($path, strlen('/image/'))];
    }

    return [$path];
  }

  #[Override]
  public function findByShareable(string $resourceId): ?ShareView {
    return $this->createQueryBuilder('s')
      ->where('IDENTITY(s.resource) = :resourceId')
      ->setParameter('resourceId', $resourceId)
      ->setMaxResults(1)
      ->getQuery()
      ->getOneOrNullResult();
  }

  #[Override]
  public function findAllByShareable(string $resourceId): array {
    return $this->createQueryBuilder('s')
      ->addSelect('shortUrl')
      ->leftJoin('s.shortUrl', 'shortUrl')
      ->where('IDENTITY(s.resource) = :resourceId')
      ->setParameter('resourceId', $resourceId)
      ->orderBy('s.createdAt', 'DESC')
      ->getQuery()
      ->getResult();
  }

  #[Override]
  public function findAllUnpublished(): iterable {
    return $this->createQueryBuilder('s')
      ->where('s.accessControl.isPublished = :isPublished')
      ->setParameter('isPublished', false)
      ->getQuery()
      ->toIterable();
  }

  /**
   * @param ShareListFilter $filter
   * @return Paginator<ShareView>
   */
  #[Override]
  public function getShareList(ShareListFilter $filter): Paginator {
    $qb = $this->buildShareListQuery($filter)
      ->addSelect('res', 'user', 'shortUrl')
      ->leftJoin('res.user', 'user')
      ->leftJoin('s.shortUrl', 'shortUrl');

    if ($limit = $filter->getLimit()) {
      $qb->setMaxResults($limit + 1);

      if ($cursor = $filter->getCursor()) {
        $this->applyCursorPagination(
          $qb,
          $cursor,
          $filter->getOrderBy() ?? 'createdAt',
          $filter->getOrder() ?? 'desc',
          'uuid',
          's'
        );
      }
    }

    $qb->orderBy('s.' . ($filter->getOrderBy() ?? 'createdAt'), $filter->getOrder() ?? 'desc')
      ->addOrderBy('s.uuid', $filter->getOrder() ?? 'desc');

    return new Paginator($qb);
  }

  #[Override]
  public function countShareList(ShareListFilter $filter): int {
    $qb = $this->buildShareListQuery($filter)
      ->select('COUNT(DISTINCT s.uuid)');

    return (int) $qb->getQuery()->getSingleScalarResult();
  }

  private function buildShareListQuery(ShareListFilter $filter): QueryBuilder {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(ShareView::class, 's')
      ->select('s')
      ->join('s.resource', 'res')
      ->where('s.accessControl.isPublished = :isPublished')
      ->setParameter('isPublished', true);

    if ($type = $filter->getType()) {
      $qb->andWhere('res.type = :type')
        ->setParameter('type', $type);
    }

    if ($shareableId = $filter->getShareableId()) {
      $qb->andWhere('IDENTITY(s.resource) = :shareableId')
        ->setParameter('shareableId', $shareableId);
    }

    if ($userId = $filter->getUserId()) {
      $this->applyUserScope($qb, $userId);
    }

    if ($searchTerm = trim($filter->getSearchTerm() ?? '')) {
      $this->applySearchFilter($qb, $searchTerm);
    }

    $this->applyExpiryFilter($qb, $filter->getExpiry());
    $this->applyProtectionFilter($qb, $filter->getProtection());

    return $qb;
  }

  private function applyUserScope(QueryBuilder $qb, string $userId): void {
    $qb->andWhere('res.user = :userId')
      ->setParameter('userId', $userId);
  }

  private function applySearchFilter(QueryBuilder $qb, string $searchTerm): void {
    $qb->leftJoin(MediaView::class, 'searchImg', Join::WITH, 'searchImg.uuid = res.uuid')
      ->leftJoin(CollectionView::class, 'searchCol', Join::WITH, 'searchCol.uuid = res.uuid')
      ->andWhere($qb->expr()->orX(
        'LOWER(searchImg.attributes.fileName) LIKE LOWER(:searchTerm)',
        'LOWER(searchCol.name) LIKE LOWER(:searchTerm)',
      ))
      ->setParameter('searchTerm', '%' . $searchTerm . '%');
  }

  private function applyExpiryFilter(QueryBuilder $qb, ?ShareExpiryFilter $expiry): void {
    match ($expiry) {
      null, ShareExpiryFilter::Any => null,
      ShareExpiryFilter::HasExpiry => $qb
        ->andWhere('s.accessControl.expiresAt IS NOT NULL')
        ->andWhere('s.accessControl.expiresAt > :now')
        ->setParameter('now', DateTime::now()),
      ShareExpiryFilter::Expired => $qb
        ->andWhere('s.accessControl.expiresAt IS NOT NULL')
        ->andWhere('s.accessControl.expiresAt <= :now')
        ->setParameter('now', DateTime::now()),
      ShareExpiryFilter::NoExpiry => $qb
        ->andWhere('s.accessControl.expiresAt IS NULL'),
    };
  }

  private function applyProtectionFilter(QueryBuilder $qb, ?ShareProtectionFilter $protection): void {
    match ($protection) {
      null, ShareProtectionFilter::Any => null,
      ShareProtectionFilter::PasswordProtected => $qb
        ->andWhere('s.accessControl.passwordHash IS NOT NULL'),
      ShareProtectionFilter::NoPassword => $qb
        ->andWhere('s.accessControl.passwordHash IS NULL'),
    };
  }
}
