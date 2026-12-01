<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\ValueObject;

final readonly class CollectionArchive {
  /**
   * @param list<CollectionArchiveEntry> $entries
   */
  public function __construct(
    private string $name,
    private array $entries,
  ) {
  }

  public function getName(): string {
    return $this->name;
  }

  /**
   * @return list<CollectionArchiveEntry>
   */
  public function getEntries(): array {
    return $this->entries;
  }

  public function isEmpty(): bool {
    return $this->entries === [];
  }
}
