<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Tests\Integration\Http\Double\FaultyStorage;

final class FaultKernel extends HttpTestKernel {
  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->register(FaultyStorage::class)
      ->setDecoratedService(StorageInterface::class)
      ->setArguments([new Reference(FaultyStorage::class . '.inner')]);
  }
}
