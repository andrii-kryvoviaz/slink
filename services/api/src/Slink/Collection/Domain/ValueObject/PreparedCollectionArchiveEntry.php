<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\ValueObject;

use Slink\Shared\Domain\Archive\ArchiveFile;

final readonly class PreparedCollectionArchiveEntry {
  public function __construct(
    private string $storageFileName,
    private ArchiveFile $file,
  ) {
  }

  public function getStorageFileName(): string {
    return $this->storageFileName;
  }

  public function getFile(): ArchiveFile {
    return $this->file;
  }
}
