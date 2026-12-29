<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Format;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS_CONSTANT)]
final readonly class Mime {
  /** @var list<string> */
  public array $types;

  public function __construct(string $type, string ...$aliases) {
    $this->types = [$type, ...array_values($aliases)];
  }
}
