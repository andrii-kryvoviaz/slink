<?php

declare(strict_types=1);

namespace Tests\Integration\Migration;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class StatementListener implements Middleware {
  private static ?\Closure $listener = null;

  public static function listen(?\Closure $listener): void {
    self::$listener = $listener;
  }

  public static function notify(): void {
    if (self::$listener !== null) {
      (self::$listener)();
    }
  }

  #[\Override]
  public function wrap(Driver $driver): Driver {
    return new class ($driver) extends AbstractDriverMiddleware {
      #[\Override]
      public function connect(#[\SensitiveParameter] array $params): Connection {
        return new class (parent::connect($params)) extends AbstractConnectionMiddleware {
          #[\Override]
          public function prepare(string $sql): Statement {
            StatementListener::notify();

            return parent::prepare($sql);
          }

          #[\Override]
          public function query(string $sql): Result {
            $result = parent::query($sql);
            StatementListener::notify();

            return $result;
          }

          #[\Override]
          public function exec(string $sql): int|string {
            $affected = parent::exec($sql);
            StatementListener::notify();

            return $affected;
          }

          #[\Override]
          public function commit(): void {
            parent::commit();
            StatementListener::notify();
          }
        };
      }
    };
  }
}
