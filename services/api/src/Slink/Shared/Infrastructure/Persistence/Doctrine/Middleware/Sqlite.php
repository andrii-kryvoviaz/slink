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
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsMiddleware]
final class Sqlite implements Middleware {
  public function __construct(
    #[Autowire(env: 'bool:DATABASE_WAL_ENABLED')]
    private readonly bool $wal = true,
  ) {
  }

  public function wrap(Driver $driver): Driver {
    $journal = 'DELETE';
    if ($this->wal) {
      $journal = 'WAL';
    }

    return new class($driver, $journal) extends AbstractDriverMiddleware {
      public function __construct(Driver $driver, private readonly string $journal) {
        parent::__construct($driver);
      }

      #[\Override]
      public function connect(#[SensitiveParameter] array $params): Connection {
        $connection = parent::connect($params);
        $native = $connection->getNativeConnection();

        if ($native instanceof Pdo) {
          $native->setAttribute(Pdo::ATTR_TRANSACTION_MODE, Pdo::TRANSACTION_MODE_IMMEDIATE);
          $this->journal($native);
        }

        return $connection;
      }

      private function journal(Pdo $native): void {
        try {
          $native->exec('PRAGMA journal_mode = ' . $this->journal);
        } catch (\PDOException) {
        }
      }
    };
  }
}
