<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Enum;

enum Poster: string {
  case None = 'none';
  case Pending = 'pending';
  case Ready = 'ready';
}
