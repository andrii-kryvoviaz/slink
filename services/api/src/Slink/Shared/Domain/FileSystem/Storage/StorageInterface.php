<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

interface StorageInterface {
  public function images(): StoreInterface;

  public function cache(): StoreInterface;
}
