<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\ValueObject;

use Slink\Shared\Domain\Archive\ArchiveFile;

final readonly class CollectionArchive {
  /**
   * @param list<array{fileName: string, size: int}> $files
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
      $name = $file['fileName'];
      $entries[] = new CollectionArchiveEntry(
        $name,
        new ArchiveFile(sprintf('%0*d-%s', $width, $index + 1, $name), $file['size']),
      );
    }
    return $entries;
  }
}
