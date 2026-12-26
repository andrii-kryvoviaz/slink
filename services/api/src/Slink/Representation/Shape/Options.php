<?php

declare(strict_types=1);

namespace Slink\Representation\Shape;

use Slink\Feed\Domain\ValueObject\Audience;

final readonly class Options {
  public function __construct(
    public ?string $viewerUserId = null,
    public bool $withTags = false,
    public ?string $collectionId = null,
    public bool $explore = true,
    public bool $counted = true,
    public bool $detailed = false,
  ) {
  }

  public function audience(): Audience {
    return new Audience($this->viewerUserId, $this->explore);
  }
}
