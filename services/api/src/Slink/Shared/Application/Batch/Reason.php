<?php

declare(strict_types=1);

namespace Slink\Shared\Application\Batch;

use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\Exception\NotFoundException;
use Throwable;

enum Reason: string {
  case NotFound = 'not_found';
  case Forbidden = 'forbidden';
  case Failed = 'failed';

  public static function of(Throwable $error): self {
    return match (true) {
      $error instanceof NotFoundException => self::NotFound,
      $error instanceof ForbiddenException => self::Forbidden,
      default => self::Failed,
    };
  }
}
