<?php

declare(strict_types=1);

namespace Slink\Notification\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Override;
use Slink\Notification\Domain\Filter\NotificationListFilter;
use Slink\Notification\Domain\Repository\NotificationRepositoryInterface;
use Slink\Notification\Infrastructure\ReadModel\View\NotificationView;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;

final class NotificationRepository extends AbstractRepository implements NotificationRepositoryInterface {
  #[Override]
  protected static function entityClass(): string {
    return NotificationView::class;
  }

  #[Override]
  public function add(NotificationView $notification): void {
    $this->getEntityManager()->persist($notification);
  }

  #[Override]
  public function oneById(string $id): NotificationView {
    $qb = $this->getEntityManager()
      ->createQueryBuilder()
      ->from(NotificationView::class, 'n')
      ->select('n')
      ->where('n.uuid = :id')
      ->setParameter('id', $id);

    return $this->oneOrException($qb);
  }

  #[Override]
  public function findByUserId(string $userId, NotificationListFilter $filter, int $page = 1, int $limit = 20): Paginator {
    $qb = $this->createQueryBuilder('n')
      ->join('n.user', 'u')
      ->join('n.reference', 'r')
      ->addSelect('r')
      ->leftJoin('n.relatedComment', 'c')
      ->addSelect('c')
      ->leftJoin('c.referencedComment', 'pc')
      ->addSelect('pc')
      ->where('u.uuid = :userId')
      ->setParameter('userId', $userId)
      ->orderBy('n.createdAt', 'DESC')
      ->addOrderBy('n.uuid', 'DESC');

    $this->applyFilter($qb, $filter);

    return $this->paginate($qb, $page, $limit);
  }

  private function applyFilter(QueryBuilder $qb, NotificationListFilter $filter): void {
    if ($filter->getType() !== null) {
      $qb->andWhere('n.type = :type')->setParameter('type', $filter->getType());
    }

    if ($filter->isUnreadOnly()) {
      $qb->andWhere('n.isRead = :isRead')->setParameter('isRead', false);
    }
  }

  #[Override]
  public function existsByUserId(string $userId): bool {
    $result = $this->createQueryBuilder('n')
      ->select('1')
      ->join('n.user', 'u')
      ->where('u.uuid = :userId')
      ->setParameter('userId', $userId)
      ->setMaxResults(1)
      ->getQuery()
      ->getOneOrNullResult();

    return (bool) $result;
  }

  #[Override]
  public function countUnreadByUserId(string $userId): int {
    return (int) $this->createQueryBuilder('n')
      ->select('COUNT(n.uuid)')
      ->join('n.user', 'u')
      ->join('n.reference', 'r')
      ->where('u.uuid = :userId')
      ->andWhere('n.isRead = :isRead')
      ->setParameter('userId', $userId)
      ->setParameter('isRead', false)
      ->getQuery()
      ->getSingleScalarResult();
  }

  #[Override]
  public function markAllAsReadByUserId(string $userId): void {
    $this->createQueryBuilder('n')
      ->update()
      ->set('n.isRead', ':isRead')
      ->set('n.readAt', ':readAt')
      ->where('n.user = :userId')
      ->andWhere('n.isRead = :notRead')
      ->setParameter('isRead', true)
      ->setParameter('readAt', new \DateTimeImmutable())
      ->setParameter('notRead', false)
      ->setParameter('userId', $userId)
      ->getQuery()
      ->execute();
  }

  #[Override]
  public function deleteByUserId(string $userId): void {
    $this->getEntityManager()
      ->createQueryBuilder()
      ->delete(NotificationView::class, 'n')
      ->where('n.user = :userId')
      ->setParameter('userId', $userId)
      ->getQuery()
      ->execute();
  }

  #[Override]
  public function deleteByImageId(string $imageId): void {
    $this->getEntityManager()
      ->createQueryBuilder()
      ->delete(NotificationView::class, 'n')
      ->where('n.reference = :imageId')
      ->setParameter('imageId', $imageId)
      ->getQuery()
      ->execute();
  }

  #[Override]
  public function detachActor(string $actorId): void {
    $this->createQueryBuilder('n')
      ->update()
      ->set('n.actor', 'NULL')
      ->where('n.actor = :actorId')
      ->setParameter('actorId', $actorId)
      ->getQuery()
      ->execute();
  }
}
