<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
final readonly class Alias {
  public function __construct(
    public string $name,
  ) {
  }
}
