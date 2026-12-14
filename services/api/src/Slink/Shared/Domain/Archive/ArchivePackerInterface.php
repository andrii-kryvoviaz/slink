<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Archive;

interface ArchivePackerInterface {
  public function format(): ArchiveFormat;

  /**
   * @param list<ArchiveFile> $files
   */
  public function size(array $files): int;

  /** @param resource $outputStream */
  public function open(mixed $outputStream): ArchivePackageInterface;
}
