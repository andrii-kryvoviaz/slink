<?php

declare(strict_types=1);

namespace Tests\Integration\Http\Double;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Driver\Statement;

final class WriteInterleaver implements Middleware {
  private const string DIRECT_WRITE = 'DELETE FROM item WHERE uuid IN';

  private static ?\Closure $write = null;

  public static function before(?\Closure $write): void {
    self::$write = $write;
  }

  public static function hasRun(): bool {
    return self::$write === null;
  }

  public static function notify(string $sql): void {
    if (self::$write === null || !\str_starts_with($sql, self::DIRECT_WRITE)) {
      return;
    }

    $write = self::$write;
    self::$write = null;
    $write();
  }

  #[\Override]
  public function wrap(Driver $driver): Driver {
    return new class ($driver) extends AbstractDriverMiddleware {
      #[\Override]
      public function connect(#[\SensitiveParameter] array $params): Connection {
        return new class (parent::connect($params)) extends AbstractConnectionMiddleware {
          #[\Override]
          public function prepare(string $sql): Statement {
            WriteInterleaver::notify($sql);

            return parent::prepare($sql);
          }
        };
      }
    };
  }
}
