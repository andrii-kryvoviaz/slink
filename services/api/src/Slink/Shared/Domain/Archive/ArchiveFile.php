<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Archive;

use InvalidArgumentException;

final readonly class ArchiveFile {
  public function __construct(
    private string $name,
    private int $size,
  ) {
    if ($size < 0) {
      throw new InvalidArgumentException('Archive file size cannot be negative');
    }
  }

  public function name(): string {
    return $this->name;
  }

  public function size(): int {
    return $this->size;
  }
}
