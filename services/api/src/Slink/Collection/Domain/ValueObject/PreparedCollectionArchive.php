<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\ValueObject;

use Slink\Shared\Domain\Archive\ArchiveFile;

final readonly class PreparedCollectionArchive {
  /**
   * @param array<string, ArchiveFile> $entries
   */
  public function __construct(
    private string $name,
    private array $entries,
    private int $size,
  ) {
  }

  public function getName(): string {
    return $this->name;
  }

  /**
   * @return array<string, ArchiveFile>
   */
  public function getEntries(): array {
    return $this->entries;
  }

  public function getSize(): int {
    return $this->size;
  }

}
