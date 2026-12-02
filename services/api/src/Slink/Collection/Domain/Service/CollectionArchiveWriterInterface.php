<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\Service;

use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;
use Slink\Shared\Domain\Archive\ArchiveFormat;

interface CollectionArchiveWriterInterface {
  public function format(): ArchiveFormat;

  public function prepare(CollectionArchive $archive): PreparedCollectionArchive;

  /**
   * @param resource $outputStream
   */
  public function write(PreparedCollectionArchive $archive, mixed $outputStream): void;
}
