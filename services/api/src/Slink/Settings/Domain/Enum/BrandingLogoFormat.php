<?php

declare(strict_types=1);

namespace Slink\Settings\Domain\Enum;

use Slink\Shared\Domain\FileSystem\Storage\Key;

enum BrandingLogoFormat: string {
  case Svg = 'image/svg+xml';
  case Png = 'image/png';

  public static function isSvgMimeType(string $mimeType): bool {
    return self::tryFrom($mimeType) === self::Svg;
  }

  public static function fromUploadedMimeType(?string $mimeType): self {
    if ($mimeType === self::Svg->value) {
      return self::Svg;
    }

    return self::Png;
  }

  public function key(): Key {
    return match ($this) {
      self::Svg => Key::of('branding-logo', 'svg'),
      self::Png => Key::of('branding-logo', 'png'),
    };
  }

  public function mimeType(): string {
    return $this->value;
  }

  public function requiresConversion(): bool {
    return $this === self::Png;
  }
}
