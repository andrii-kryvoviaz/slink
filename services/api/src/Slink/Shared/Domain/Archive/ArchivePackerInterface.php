<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Archive;

interface ArchivePackerInterface {
  public function format(): ArchiveFormat;

  /**
   * Exact byte length of the archive these files produce, computed without reading them.
   *
   * @param list<ArchiveFile> $files
   */
  public function size(array $files): int;

  /** @param resource $outputStream */
  public function open(mixed $outputStream): ArchivePackageInterface;
}
