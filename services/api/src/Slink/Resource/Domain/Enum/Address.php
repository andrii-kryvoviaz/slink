<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Enum;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
final readonly class Address {
  public function __construct(
    public Segment $segment,
  ) {
  }
}
