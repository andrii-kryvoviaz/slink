<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Listener;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Migrations\Event\MigrationsVersionEventArgs;
use Doctrine\Migrations\Events;
use Doctrine\Migrations\Exception\AbortMigration;

#[AsDoctrineListener(event: Events::onMigrationsVersionExecuting, connection: 'read_model')]
#[AsDoctrineListener(event: Events::onMigrationsVersionExecuted, connection: 'read_model')]
#[AsDoctrineListener(event: Events::onMigrationsVersionSkipped, connection: 'read_model')]
final class Enforcement {
  public function onMigrationsVersionExecuting(MigrationsVersionEventArgs $args): void {
    $connection = $args->getConnection();
    $connection->executeStatement('PRAGMA foreign_keys = OFF');

    if ((int) $connection->fetchOne('PRAGMA foreign_keys') === 1) {
      throw new AbortMigration('Foreign keys stay on inside a transaction, run the migrations without --all-or-nothing.');
    }
  }

  public function onMigrationsVersionExecuted(MigrationsVersionEventArgs $args): void {
    $args->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
  }

  public function onMigrationsVersionSkipped(MigrationsVersionEventArgs $args): void {
    $args->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
  }
}
