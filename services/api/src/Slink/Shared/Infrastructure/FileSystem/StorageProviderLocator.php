<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\FileSystem;

use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Slink\Shared\Domain\Enum\StorageProvider;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

final readonly class StorageProviderLocator {
  public function __construct(
    #[AutowireLocator(ProviderInterface::class, defaultIndexMethod: 'getAlias')]
    private ContainerInterface $locator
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
}