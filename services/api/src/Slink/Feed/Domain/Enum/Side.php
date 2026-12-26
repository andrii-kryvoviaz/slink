<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Enum;

enum Side: string {
  case Before = 'before';
  case After = 'after';
}
