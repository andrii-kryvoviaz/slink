<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\ValueObject;

use Closure;
use Slink\Shared\Domain\Archive\ArchiveFormat;

final readonly class PreparedCollectionArchive {
  /**
   * @param Closure(resource): void $write
   */
  public function __construct(
    private string $name,
    private ArchiveFormat $format,
    private int $size,
    private Closure $write,
  ) {
  }

  public function getName(): string {
    return $this->name;
  }

  public function getFormat(): ArchiveFormat {
    return $this->format;
  }

  public function getSize(): int {
    return $this->size;
  }

  /**
   * @param resource $outputStream
   */
  public function writeTo(mixed $outputStream): void {
    ($this->write)($outputStream);
  }
}
