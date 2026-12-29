<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Driver\AbstractSQLiteDriver\Middleware\EnableForeignKeys;
use Slink\Shared\Infrastructure\Kernel;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class EnforcingKernel extends Kernel {
  #[\Override]
  protected function build(ContainerBuilder $container): void {
    parent::build($container);

    $container->register(EnableForeignKeys::class)->addTag('doctrine.middleware');
  }
}
