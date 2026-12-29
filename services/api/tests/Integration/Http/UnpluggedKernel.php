<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;

abstract class UnpluggedKernel extends HttpTestKernel {
  abstract protected function plugPoint(): string;

  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->addCompilerPass(new class($this->plugPoint()) implements CompilerPassInterface {
      public function __construct(private readonly string $tag) {}

      #[\Override]
      public function process(ContainerBuilder $container): void {
        foreach (\array_keys($container->findTaggedServiceIds($this->tag)) as $id) {
          $container->getDefinition($id)->clearTag($this->tag);
        }
      }
    }, PassConfig::TYPE_BEFORE_OPTIMIZATION, -1000);
  }
}
