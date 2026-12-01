<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Service;

use Slink\Collection\Domain\Service\CollectionArchiveWriterInterface;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchiveEntry;
use Slink\Shared\Domain\Archive\ArchiveFile;
use Slink\Shared\Domain\Archive\ArchiveFormat;
use Slink\Shared\Domain\Archive\ArchivePackerInterface;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Infrastructure\Exception\NotFoundException;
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

    foreach ($archive->getEntries() as $entry) {
      try {
        $size = $this->storage->fileSize($entry->getStorageFileName());
      } catch (NotFoundException) {
        continue;
      }

      $entries[] = new PreparedCollectionArchiveEntry(
        $entry->getStorageFileName(),
        new ArchiveFile($entry->getArchiveFileName(), $size),
      );
    }

    $files = array_map(
      static fn (PreparedCollectionArchiveEntry $entry): ArchiveFile => $entry->getFile(),
      $entries,
    );

    return new PreparedCollectionArchive($archive->getName(), $entries, $this->packer->size($files));
  }

  public function write(PreparedCollectionArchive $archive, mixed $outputStream): void {
    $package = $this->packer->open($outputStream);

    foreach ($archive->getEntries() as $entry) {
      $file = $this->storage->readStream($entry->getStorageFileName());
      $package->add($entry->getFile(), $file->resource());
      unset($file);
    }

    $package->finish();
  }
}
