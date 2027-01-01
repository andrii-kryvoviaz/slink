<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Enum;

enum ViewCount {
  case Counted;
  case Skipped;
}
