<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Search;

use Doctrine\ORM\Query\Expr\Orx;
use Doctrine\ORM\QueryBuilder;

trait Search {
  private function applySearch(
    QueryBuilder $qb,
    string $term,
    ?string $searchBy,
    string $userAlias,
    string ...$textPaths,
  ): void {
    if ($searchBy === 'hashtag') {
      $qb->andWhere($this->matches($qb, $textPaths, ':hashtagTerm'))
        ->setParameter('hashtagTerm', '%#' . ltrim($term, '#') . '%');

      return;
    }

    $userPaths = ["{$userAlias}.username", "{$userAlias}.displayName"];
    $paths = match ($searchBy) {
      'user' => $userPaths,
      'description' => $textPaths,
      default => [...$userPaths, ...$textPaths],
    };

    $qb->andWhere($this->matches($qb, $paths, ':searchTerm'))
      ->setParameter('searchTerm', '%' . $term . '%');
  }

  /**
   * @param array<string> $paths
   */
  private function matches(QueryBuilder $qb, array $paths, string $parameter): Orx {
    $matches = $qb->expr()->orX();

    foreach ($paths as $path) {
      $matches->add("LOWER({$path}) LIKE LOWER({$parameter})");
    }

    return $matches;
  }
}
