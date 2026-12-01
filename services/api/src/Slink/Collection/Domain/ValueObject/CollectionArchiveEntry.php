<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\ValueObject;

final readonly class CollectionArchiveEntry {
  public function __construct(
    private string $storageFileName,
    private string $archiveFileName,
  ) {
  }

  public function getStorageFileName(): string {
    return $this->storageFileName;
  }

  public function getArchiveFileName(): string {
    return $this->archiveFileName;
  }
}
