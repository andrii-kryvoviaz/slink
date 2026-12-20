<?php

declare(strict_types=1);

namespace Slink\Collection\Application\Service;

use Psr\Log\LoggerInterface;
use Slink\Collection\Domain\Service\CollectionArchiveWriterInterface;
use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\CollectionArchiveEntry;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Shared\Domain\Archive\ArchiveFile;
use Slink\Shared\Domain\Archive\ArchivePackerInterface;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Throwable;

#[AsAlias(CollectionArchiveWriterInterface::class)]
final readonly class CollectionArchiveWriter implements CollectionArchiveWriterInterface {
  public function __construct(
    private StorageInterface $storage,
    private ArchivePackerInterface $packer,
    private LoggerInterface $logger,
  ) {
  }

  public function prepare(CollectionArchive $archive): PreparedCollectionArchive {
    $entries = $archive->getEntries();
    $files = array_map(static fn (CollectionArchiveEntry $entry): ArchiveFile => $entry->getFile(), $entries);

    return new PreparedCollectionArchive(
      $archive->getName(),
      $this->packer->format(),
      $this->packer->size($files),
      fn ($outputStream) => $this->write($entries, $outputStream),
    );
  }

  /**
   * @param list<CollectionArchiveEntry> $entries
   * @param resource $outputStream
   */
  private function write(array $entries, mixed $outputStream): void {
    try {
      $package = $this->packer->open($outputStream);

      foreach ($entries as $entry) {
        $file = $this->storage->images()->stream(Key::parse($entry->getStorageFileName()));
        $package->add($entry->getFile(), $file->resource());
        unset($file);
      }

      $package->finish();
    } catch (Throwable $exception) {
      $this->logger->error('Collection archive download aborted mid-stream', ['exception' => $exception]);
    }
  }
}
