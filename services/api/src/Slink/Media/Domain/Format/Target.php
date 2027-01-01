<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
final readonly class Target {
  public function __construct(
    public string $label,
    public bool $lossy = true,
    public bool $animated = false,
  ) {
  }
}
