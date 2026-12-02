<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\ValueObject;

final readonly class CollectionArchive {
  /**
   * @param list<string> $files
   */
  public function __construct(
    private string $name,
    private array $files,
  ) {
  }

  public function getName(): string {
    return $this->name;
  }

  /**
   * @return list<CollectionArchiveEntry>
   */
  public function getEntries(): array {
    $width = strlen((string) count($this->files));
    $entries = [];
    foreach ($this->files as $index => $file) {
      $entries[] = new CollectionArchiveEntry($file, sprintf('%0*d-%s', $width, $index + 1, $file));
    }
    return $entries;
  }
}
