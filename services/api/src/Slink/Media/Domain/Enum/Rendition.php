<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Enum;

enum Rendition {
  case Preview;
  case Thumbnail;

  public function format(): ?string {
    return match ($this) {
      self::Preview => null,
      self::Thumbnail => MediaFormat::Webp->value,
    };
  }

  /**
   * @return array<string, int|bool>
   */
  public function transforms(): array {
    return match ($this) {
      self::Preview => ['width' => 1920],
      self::Thumbnail => ['width' => 80, 'height' => 80, 'crop' => true],
    };
  }
}
