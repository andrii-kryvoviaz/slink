<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\FileSystem\Storage;

interface StorageInterface {
  public function files(): StoreInterface;

  public function cache(): StoreInterface;
}
