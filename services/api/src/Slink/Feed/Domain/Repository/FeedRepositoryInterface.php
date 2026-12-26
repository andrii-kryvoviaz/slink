<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Repository;

use Slink\Feed\Domain\Feed;

interface FeedRepositoryInterface {
  public function add(Feed $feed): void;

  public function remove(Feed $feed): void;

  public function oneById(string $id): Feed;

  public function findById(string $id): ?Feed;

  public function explore(): Feed;
}
