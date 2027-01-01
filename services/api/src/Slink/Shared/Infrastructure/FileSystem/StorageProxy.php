<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem;

use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(StorageInterface::class)]
final readonly class StorageProxy implements StorageInterface {
  public function __construct(
    private StorageProviderLocator $locator,
  ) {
  }

  public function media(): StoreInterface {
    return $this->locator->active()->store(Area::Media);
  }

  public function cache(): StoreInterface {
    return $this->locator->active()->store(Area::Cache);
  }
}
