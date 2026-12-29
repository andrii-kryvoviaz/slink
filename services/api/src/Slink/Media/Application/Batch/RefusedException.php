<?php

declare(strict_types=1);

namespace Slink\Media\Application\Batch;

use RuntimeException;
use Throwable;

final class RefusedException extends RuntimeException {
  public function __construct(
    public readonly Throwable $cause,
  ) {
    parent::__construct($cause->getMessage(), previous: $cause);
  }
}
