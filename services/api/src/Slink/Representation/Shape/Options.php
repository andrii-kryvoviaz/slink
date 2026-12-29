<?php

declare(strict_types=1);

namespace Slink\Representation\Shape;

final readonly class Options {
  public function __construct(
    public bool $withTags = false,
    public ?string $collectionId = null,
    public bool $counted = true,
    public bool $detailed = false,
  ) {
  }
}
