<?php

declare(strict_types=1);

namespace Slink\Shared\Domain\Contract;

interface TopicInterface extends \Stringable {
  public static function tryFrom(string $value): ?self;
}
