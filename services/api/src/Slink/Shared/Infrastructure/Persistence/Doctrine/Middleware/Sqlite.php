<?php

declare(strict_types=1);

namespace Slink\Shared\Infrastructure\Persistence\Doctrine\Middleware;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Pdo\Sqlite as Pdo;
use SensitiveParameter;

#[AsMiddleware]
final class Sqlite implements Middleware {
  public function wrap(Driver $driver): Driver {
    return new class($driver) extends AbstractDriverMiddleware {
      #[\Override]
      public function connect(#[SensitiveParameter] array $params): Connection {
        $connection = parent::connect($params);
        $native = $connection->getNativeConnection();

        if ($native instanceof Pdo) {
          $native->setAttribute(Pdo::ATTR_TRANSACTION_MODE, Pdo::TRANSACTION_MODE_IMMEDIATE);
          $native->exec('PRAGMA journal_mode = WAL');
        }

        return $connection;
      }
    };
  }
}
