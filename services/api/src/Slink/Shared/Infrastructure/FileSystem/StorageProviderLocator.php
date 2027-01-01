<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Slink\Settings\Domain\Provider\ConfigurationProviderInterface;
use Slink\Shared\Domain\Enum\StorageProvider;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

final readonly class StorageProviderLocator {
  public function __construct(
    #[AutowireLocator(ProviderInterface::class)]
    private ContainerInterface $locator,
    private ConfigurationProviderInterface $configurationProvider,
  ) {
  }
  
  /**
   * @throws ContainerExceptionInterface
   * @throws NotFoundExceptionInterface
   */
  public function get(StorageProvider $provider): ProviderInterface {
    $service = $this->locator->get($provider->value);

    if (!$service instanceof ProviderInterface) {
      throw new \LogicException(sprintf('Storage provider "%s" is misconfigured.', $provider->value));
    }

    return $service;
  }

  /**
   * @throws ContainerExceptionInterface
   * @throws NotFoundExceptionInterface
   */
  public function active(): ProviderInterface {
    return $this->get(StorageProvider::from($this->configurationProvider->get('storage.provider')));
  }
}