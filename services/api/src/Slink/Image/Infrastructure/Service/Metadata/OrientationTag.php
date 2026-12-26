<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service\Metadata;

final class OrientationTag {
  private const int TAG = 0x0112;
  private const int SHORT = 3;

  public static function encode(int $orientation): string {
    return "II*\0"
      . \pack('V', 8)
      . \pack('v', 1)
      . \pack('vvVvv', self::TAG, self::SHORT, 1, $orientation, 0)
      . \pack('V', 0);
  }
}
