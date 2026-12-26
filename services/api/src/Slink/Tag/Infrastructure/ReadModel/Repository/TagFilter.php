<?php

declare(strict_types=1);

namespace Slink\Tag\Infrastructure\ReadModel\Repository;

use Doctrine\ORM\QueryBuilder;
use Slink\Image\Domain\Filter\TagFilterData;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;

trait TagFilter {
  private function applyTagFilter(QueryBuilder $qb, string $alias, TagFilterData $filter): void {
    if (!$filter->hasTagFilters()) {
      return;
    }

    if ($filter->requireAllTags()) {
      foreach ($filter->getTagPaths() as $index => $tagPath) {
        $this->matchTagPaths($qb, $alias, "subTag{$index}", [$tagPath]);
      }

      return;
    }

    $this->matchTagPaths($qb, $alias, 'subTag', $filter->getTagPaths());
  }

  /**
   * @param array<string> $tagPaths
   */
  private function matchTagPaths(QueryBuilder $qb, string $alias, string $tagAlias, array $tagPaths): void {
    $conditions = [];

    foreach ($tagPaths as $index => $tagPath) {
      $conditions[] = "{$tagAlias}.path = :{$tagAlias}Path{$index} OR {$tagAlias}.path LIKE :{$tagAlias}PathLike{$index}";
      $qb->setParameter("{$tagAlias}Path{$index}", $tagPath)
        ->setParameter("{$tagAlias}PathLike{$index}", $tagPath . '/%');
    }

    $subquery = $qb->getEntityManager()
      ->createQueryBuilder()
      ->select('1')
      ->from(ResourceView::class, "{$tagAlias}Owner")
      ->join("{$tagAlias}Owner.tags", $tagAlias)
      ->where("{$tagAlias}Owner.uuid = {$alias}.uuid")
      ->andWhere('(' . implode(' OR ', $conditions) . ')')
      ->getDQL();

    $qb->andWhere($qb->expr()->exists($subquery));
  }
}
