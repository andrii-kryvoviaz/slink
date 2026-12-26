<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Media\Infrastructure\Service\MediaResourceAdapter;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Resource\Domain\Service\ResourceAdapterInterface;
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

  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->register('tests.reel.resource', MediaResourceAdapter::class)
      ->setAutowired(true)
      ->addTag(ResourceAdapterInterface::class, [ResourceAdapterInterface::class => ResourceType::Video->value]);
  }
}
