<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

final readonly class Audience {
  public function __construct(
    public ?string $viewerId = null,
    public bool $explore = false,
  ) {
  }
}
