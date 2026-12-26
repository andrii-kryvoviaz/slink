<?php

declare(strict_types=1);

namespace Slink\Representation\Shape;

final readonly class Options {
  public function __construct(
    public ?string $viewerUserId = null,
    public bool $withTags = false,
    public ?string $collectionId = null,
  ) {
  }
}
