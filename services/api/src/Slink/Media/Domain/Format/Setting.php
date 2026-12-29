<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Setting {
  public function __construct(
    public string $key,
  ) {
  }
}
