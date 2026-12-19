<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Command;

use Slink\Shared\Domain\Exception\ConflictException;

final class Conflict {
  private const array LIMITS = ['retries' => 3];

  /**
   * @template T
   * @param callable(): T $attempt
   * @return T
   * @throws ConflictException
   */
  public static function retry(callable $attempt): mixed {
    for ($retry = 0; ; $retry++) {
      try {
        return $attempt();
      } catch (ConflictException $exception) {
        if ($retry >= self::LIMITS['retries']) {
          throw $exception;
        }
      }
    }
  }
}
