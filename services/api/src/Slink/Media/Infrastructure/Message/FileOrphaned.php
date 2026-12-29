<?php

declare(strict_types=1);

namespace Slink\Media\Infrastructure\Message;

final readonly class FileOrphaned {
  public function __construct(
    public string $key,
  ) {
  }
}
