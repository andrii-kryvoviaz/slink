<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Enum;

use Slink\Share\Domain\ValueObject\Variant;

enum Rendition {
  case Preview;
  case Thumbnail;

  public function variant(): Variant {
    return match ($this) {
      self::Preview => new Variant(width: 1920),
      self::Thumbnail => new Variant(width: 80, height: 80, crop: true, extension: MediaFormat::Webp->value),
    };
  }
}
