<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Repository;

use Slink\Feed\Domain\Feed;

interface FeedRepositoryInterface {
  public function add(Feed $feed): void;

  public function remove(Feed $feed): void;

  public function oneById(string $id): Feed;

  public function findById(string $id): ?Feed;

  /**
   * @param list<string> $ids
   * @return array<string, Feed> Map of feedId => Feed
   */
  public function collections(array $ids): array;

  public function explore(): Feed;
}
