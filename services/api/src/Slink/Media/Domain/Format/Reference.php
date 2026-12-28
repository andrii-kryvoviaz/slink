<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
final readonly class Reference {
  public function __construct(
    private int $id,
  ) {
  }

  public function isIn(int $sum): bool {
    return ($sum & 1 << $this->id - 1) !== 0;
  }
}
