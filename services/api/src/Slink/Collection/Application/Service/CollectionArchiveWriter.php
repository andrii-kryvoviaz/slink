<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Service;

use Slink\Collection\Domain\Service\CollectionArchiveWriterInterface;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Shared\Domain\Archive\ArchiveFile;
use Slink\Shared\Domain\Archive\ArchiveFormat;
use Slink\Shared\Domain\Archive\ArchivePackerInterface;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(CollectionArchiveWriterInterface::class)]
final readonly class CollectionArchiveWriter implements CollectionArchiveWriterInterface {
  public function __construct(
    private StorageInterface $storage,
    private ArchivePackerInterface $packer,
  ) {
  }

  public function format(): ArchiveFormat {
    return $this->packer->format();
  }

  public function prepare(CollectionArchive $archive): PreparedCollectionArchive {
    $entries = [];
    $names = array_map(static fn ($entry): string => $entry->getStorageFileName(), $archive->getEntries());
    $sizes = $this->storage->fileSizes($names);
    foreach ($archive->getEntries() as $entry) {
      $name = $entry->getStorageFileName();
      if (!array_key_exists($name, $sizes)) {
        continue;
      }
      $entries[$name] = new ArchiveFile($entry->getArchiveFileName(), $sizes[$name]);
    }

    return new PreparedCollectionArchive($archive->getName(), $entries, $this->packer->size(array_values($entries)));
  }

  public function write(PreparedCollectionArchive $archive, mixed $outputStream): void {
    $package = $this->packer->open($outputStream);

    foreach ($archive->getEntries() as $name => $entry) {
      $file = $this->storage->readStream($name);
      $package->add($entry, $file->resource());
      unset($file);
    }

    $package->finish();
  }
}
