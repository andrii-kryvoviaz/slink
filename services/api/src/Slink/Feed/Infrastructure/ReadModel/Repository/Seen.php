<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\QueryBuilder;
use Slink\Feed\Domain\ValueObject\Audience;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;
use Slink\User\Domain\Enum\UserStatus;

trait Seen {
  use Listed;

  /**
   * @param string[] $feedIds
   * @return array<string, int>
   */
  private function countBy(QueryBuilder $qb, string $field, array $feedIds, ?Audience $audience): array {
    if ($feedIds === []) {
      return [];
    }

    $qb->select("IDENTITY(i.{$field}) AS feedId, COUNT(i.uuid) AS itemCount")
      ->leftJoin('i.resource', 'r')
      ->andWhere("IDENTITY(i.{$field}) IN (:feedIds)")
      ->setParameter('feedIds', $feedIds)
      ->groupBy("i.{$field}");

    $this->excludeDeletedOwners($qb);
    $this->admit($qb, $audience);

    $counts = [];
    foreach ($qb->getQuery()->getResult() as $row) {
      $counts[(string) $row['feedId']] = (int) $row['itemCount'];
    }

    return $counts;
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
      $qb->setParameter('viewerId', $audience->viewerId->toString());
    }

    if ($audience->opensPublic) {
      $admitted[] = $this->listed('r');
    }

    $qb->andWhere($qb->expr()->orX(...$admitted));
  }
}
