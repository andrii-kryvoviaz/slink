<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Ffmpeg;

final readonly class Pixel {
  public const string SQUARE = 'scale=round(iw*max(' . self::SHAPE . '\,1)):round(ih/min(' . self::SHAPE . '\,1))';

  private const string SHAPE = 'if(lte(max(sar\,1/sar)\,' . self::STRETCH . ')*lte(round(if(gt(sar\,1)\,iw*sar\,ih/sar))\,' . self::SIDE . ')*lte(round(iw*ih*max(sar\,1/sar))\,' . self::AREA . ')\,sar\,1)';

  private const int STRETCH = 4;

  private const int SIDE = 16383;

  private const int AREA = 8192 * 8192;

  public static function ratio(string $shape, int $width, int $height): float {
    if (\preg_match('/^([1-9]\d*):([1-9]\d*)$/', $shape, $sides) !== 1) {
      return 1.0;
    }

    $ratio = (int) $sides[1] / (int) $sides[2];
    $stretch = \max($ratio, 1 / $ratio);
    $side = $height / $ratio;

    if ($ratio > 1) {
      $side = $width * $ratio;
    }

    if ($stretch > self::STRETCH || \round($side) > self::SIDE || \round($width * $height * $stretch) > self::AREA) {
      return 1.0;
    }

    return (float) $ratio;
  }
}
