<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem;

use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\Enum\StorageProvider;
use Slink\Shared\Domain\FileSystem\Storage\Area;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Shared\Domain\FileSystem\Storage\StoreInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

#[AsAlias(StorageInterface::class)]
final readonly class StorageProxy implements StorageInterface {
  public function __construct(
    private StorageProviderLocator $locator,
    private ConfigurationProviderInterface $configurationProvider,
  ) {
  }

  public function images(): StoreInterface {
    return $this->provider()->store(Area::Images);
  }

  public function cache(): StoreInterface {
    return $this->provider()->store(Area::Cache);
  }

  private function provider(): ProviderInterface {
    return $this->locator->get(
      StorageProvider::from($this->configurationProvider->get('storage.provider'))
    );
  }
}
