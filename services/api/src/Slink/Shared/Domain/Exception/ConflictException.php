<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Exception;

use Exception;
use Throwable;

final class ConflictException extends Exception {
  public function __construct(string $message = 'The resource was changed by another request', int $code = 0, ?Throwable $previous = null) {
    parent::__construct($message, $code, $previous);
  }
}
