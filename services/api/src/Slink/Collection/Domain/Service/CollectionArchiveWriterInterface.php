<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\Service;

use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Shared\Domain\Archive\ArchiveFormat;

interface CollectionArchiveWriterInterface {
  public function format(): ArchiveFormat;

  /**
   * Drops entries missing from storage and measures the archive, so its length can be sent up front.
   */
  public function prepare(CollectionArchive $archive): PreparedCollectionArchive;

  /**
   * @param resource $outputStream
   */
  public function write(PreparedCollectionArchive $archive, mixed $outputStream): void;
}
