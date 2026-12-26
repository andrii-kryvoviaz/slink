<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Slink\Shared\Infrastructure\Kernel;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ProbeKernel extends Kernel {
  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->prependExtensionConfig('doctrine_migrations', [
      'migrations_paths' => ['Tests\Integration\Migration\Probe' => __DIR__ . '/Probe'],
    ]);
  }
}
