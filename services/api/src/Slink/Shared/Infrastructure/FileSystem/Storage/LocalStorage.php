<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem\Storage;

use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Slink\Shared\Infrastructure\FileSystem\Store\LocalStore;

final class LocalStorage extends AbstractStorage {
  #[\Override]
  function init(ConfigurationProviderInterface $configurationProvider): void {
    $this->setServerRoot($configurationProvider->get('storage.adapter.local.dir'));
  }

  public function store(Area $area): StoreInterface {
    return new LocalStore($this->directory($area));
  }

  public static function getAlias(): string {
    return StorageProvider::Local->value;
  }
}
