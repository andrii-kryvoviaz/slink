<?php

declare(strict_types=1);

namespace Tests\Unit\Slink\Shared\Infrastructure\FileSystem\Store;

final class StuckFiles {
  /** @var resource|null */
  public $context;

  public function unlink(string $path): bool {
    return false;
  }

  /**
   * @return array{mode: int, size: int}
   */
  public function url_stat(string $path, int $flags): array {
    return ['mode' => 0o100644, 'size' => 1];
  }
}
