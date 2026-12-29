<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

use Slink\Shared\Domain\ValueObject\ID;

final readonly class Audience {
  private function __construct(
    public ?ID $viewerId,
    public bool $opensPublic,
  ) {
  }

  public static function member(ID $viewerId): self {
    return new self($viewerId, true);
  }

  public static function guest(bool $opensPublic): self {
    return new self(null, $opensPublic);
  }
}
