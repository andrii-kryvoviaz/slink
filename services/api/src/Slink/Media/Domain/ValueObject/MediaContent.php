<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

final readonly class MediaContent {
  public function __construct(
    public string $content,
    public string $mimeType,
  ) {
  }
}
