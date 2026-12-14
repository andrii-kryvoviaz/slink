<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Archive;

interface ArchivePackageInterface {
  /** @param resource $stream */
  public function add(ArchiveFile $file, mixed $stream): void;

  public function finish(): void;
}
