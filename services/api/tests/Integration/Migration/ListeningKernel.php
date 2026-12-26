<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Slink\Shared\Infrastructure\Kernel;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ListeningKernel extends Kernel {
  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->register(StatementListener::class)->addTag('doctrine.middleware');
  }
}
