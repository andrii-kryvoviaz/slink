<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Representation\Shape\Media;
use Slink\Representation\ShapeTag;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Tests\Integration\Http\Double\PosterShape;
use Tests\Integration\Http\Double\PosterType;

final class PosterKernel extends HttpTestKernel {
  #[\Override]
  public function registerContainerConfiguration(LoaderInterface $loader): void {
    parent::registerContainerConfiguration($loader);

    $loader->load(static function (ContainerBuilder $container): void {
      $container->loadFromExtension('doctrine', ['dbal' => ['types' => ['kind' => PosterType::class]]]);
    });
  }

  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->register(PosterShape::class)
      ->setArgument('$media', new Reference(Media::class))
      ->addTag(ShapeTag::Resource->value);
    $container->addCompilerPass(new class implements CompilerPassInterface {
      #[\Override]
      public function process(ContainerBuilder $container): void {
        $container->getDefinition(Media::class)->clearTag(ShapeTag::Resource->value);
      }
    }, PassConfig::TYPE_BEFORE_OPTIMIZATION, -1000);
  }
}
