<?php

declare(strict_types=1);

namespace Slink\Media\Domain\ValueObject;

use Slink\Shared\Domain\Enum\ViewCount;

final readonly class MediaContent {
  public function __construct(
    public string $content,
    public string $mimeType,
    public ViewCount $views = ViewCount::Counted,
  ) {
  }
}
