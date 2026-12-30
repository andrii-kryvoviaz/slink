<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;

final class FaultyStorage implements StorageInterface {
  public static int $failures = 0;

  public static ?\Closure $meanwhile = null;

  public function __construct(private readonly StorageInterface $inner) {
  }

  public function files(): StoreInterface {
    return new FaultyStore($this->inner->files());
  }

  public function cache(): StoreInterface {
    return $this->inner->cache();
  }
}
