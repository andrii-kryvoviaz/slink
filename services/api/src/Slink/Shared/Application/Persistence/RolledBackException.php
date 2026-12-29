<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Persistence;

use RuntimeException;
use Throwable;

final class RolledBackException extends RuntimeException {
  public function __construct(
    public readonly Throwable $cause,
  ) {
    parent::__construct($cause->getMessage(), previous: $cause);
  }
}
