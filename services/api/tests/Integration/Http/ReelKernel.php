<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Tests\Integration\Http\Double\ReelType;

final class ReelKernel extends HttpTestKernel {
  #[\Override]
  public function registerContainerConfiguration(LoaderInterface $loader): void {
    parent::registerContainerConfiguration($loader);

    $loader->load(static function (ContainerBuilder $container): void {
      $container->loadFromExtension('doctrine', ['dbal' => ['types' => ['kind' => ReelType::class]]]);
    });
  }
}
