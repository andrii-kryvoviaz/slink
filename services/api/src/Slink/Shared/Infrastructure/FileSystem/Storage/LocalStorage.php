<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\FileSystem\Store\LocalStore;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

#[AsTaggedItem(StorageProvider::Local->value)]
final class LocalStorage extends AbstractStorage {
  private ?string $root = null;

  public function reset(): void {
    $this->root = null;
  }

  public function store(Area $area): StoreInterface {
    $this->root ??= $this->configurationProvider->get('storage.adapter.local.dir');

    return new LocalStore($this->root . '/' . $this->directory($area));
  }
}
