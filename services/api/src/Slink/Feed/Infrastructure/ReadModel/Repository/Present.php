<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\ReadModel\Repository;

use Slink\User\Domain\Enum\UserStatus;

trait Present {
  private function present(string $owner): string {
    return \sprintf("(%1\$s.status IS NULL OR %1\$s.status != '%2\$s')", $owner, UserStatus::Deleted->value);
  }
}
