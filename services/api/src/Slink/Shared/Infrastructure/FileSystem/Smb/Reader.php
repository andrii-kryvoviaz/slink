<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Smb;

interface Reader {
  /**
   * @return resource
   */
  public function slice(string $path, int $offset, int $length): mixed;
}
