<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Search;

use Doctrine\ORM\QueryBuilder;

trait Search {
  private function applySearch(
    QueryBuilder $qb,
    string $term,
    ?string $searchBy,
    string $userAlias,
    string $descriptionPath,
  ): void {
    $expr = $qb->expr();

    if ($searchBy === 'user') {
      $qb->andWhere($expr->orX(
        "LOWER({$userAlias}.username) LIKE LOWER(:searchTerm)",
        "LOWER({$userAlias}.displayName) LIKE LOWER(:searchTerm)",
      ))->setParameter('searchTerm', '%' . $term . '%');

      return;
    }

    if ($searchBy === 'description') {
      $qb->andWhere("LOWER({$descriptionPath}) LIKE LOWER(:searchTerm)")
        ->setParameter('searchTerm', '%' . $term . '%');

      return;
    }

    if ($searchBy === 'hashtag') {
      $qb->andWhere("LOWER({$descriptionPath}) LIKE LOWER(:hashtagTerm)")
        ->setParameter('hashtagTerm', '%#' . ltrim($term, '#') . '%');

      return;
    }

    $qb->andWhere($expr->orX(
      "LOWER({$userAlias}.username) LIKE LOWER(:searchTerm)",
      "LOWER({$userAlias}.displayName) LIKE LOWER(:searchTerm)",
      "LOWER({$descriptionPath}) LIKE LOWER(:searchTerm)",
    ))->setParameter('searchTerm', '%' . $term . '%');
  }
}
