<?php

declare(strict_types=1);

namespace Slink\Resource\Infrastructure\ReadModel\Repository;

use Ramsey\Uuid\Uuid;
use Slink\Resource\Domain\Repository\ResourceRepositoryInterface;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\Shared\Domain\ValueObject\ID;
use Slink\Shared\Infrastructure\Persistence\ReadModel\AbstractRepository;

final class ResourceRepository extends AbstractRepository implements ResourceRepositoryInterface {
  static protected function entityClass(): string {
    return ResourceView::class;
  }

  public function add(ResourceView $resource): void {
    $this->getEntityManager()->persist($resource);
  }

  public function remove(ResourceView $resource): void {
    $this->getEntityManager()->remove($resource);
  }

  public function findById(string $id): ?ResourceView {
    if (!Uuid::isValid($id)) {
      return null;
    }

    $resource = $this->find($id);

    return $resource instanceof ResourceView ? $resource : null;
  }

  public function findByIds(array $ids): array {
    if ($ids === []) {
      return [];
    }

    $resources = $this->createQueryBuilder('resource', 'resource.uuid')
      ->addSelect('user')
      ->leftJoin('resource.user', 'user')
      ->where('resource.uuid IN (:ids)')
      ->setParameter('ids', $ids)
      ->getQuery()
      ->getResult();

    return array_replace(array_intersect_key(array_flip($ids), $resources), $resources);
  }

  public function countView(ID $resourceId, ?ID $viewerId = null): void {
    $qb = $this->createQueryBuilder('resource')
      ->update()
      ->set('resource.views', 'resource.views + 1')
      ->where('resource.uuid = :resourceId')
      ->setParameter('resourceId', $resourceId->toString());

    if ($viewerId !== null) {
      $qb->andWhere('resource.user IS NULL OR IDENTITY(resource.user) != :viewerId')
        ->setParameter('viewerId', $viewerId->toString());
    }

    $qb->getQuery()->execute();
  }
}
