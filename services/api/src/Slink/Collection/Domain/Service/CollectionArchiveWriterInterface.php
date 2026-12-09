<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\Service;

use Slink\Collection\Domain\ValueObject\CollectionArchive;
use Slink\Collection\Domain\ValueObject\PreparedCollectionArchive;

interface CollectionArchiveWriterInterface {
  public function prepare(CollectionArchive $archive): PreparedCollectionArchive;
}
