<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\ValueObject;

/**
 * A collection archive whose entries exist in storage and whose byte length is known
 * before anything is sent.
 */
final readonly class PreparedCollectionArchive {
  /**
   * @param list<PreparedCollectionArchiveEntry> $entries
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
   * @return list<PreparedCollectionArchiveEntry>
   */
  public function getEntries(): array {
    return $this->entries;
  }

  public function getSize(): int {
    return $this->size;
  }

  public function isEmpty(): bool {
    return $this->entries === [];
  }
}
