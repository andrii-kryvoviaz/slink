<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service\Metadata;

use RuntimeException;
use Slink\Media\Domain\Format\ImageFormat;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('image.metadata_scrubber')]
final class WebpScrubber implements MetadataScrubber {
  private const int PREAMBLE = 8;
  private const int EXTENDED_LENGTH = 10;
  private const int EXIF_FLAG = 0x08;
  private const int XMP_FLAG = 0x04;

  private const array RENDERING_CHUNKS = ['VP8 ', 'VP8L', 'ALPH', 'ANIM', 'ANMF', 'ICCP'];

  public function format(): ImageFormat {
    return ImageFormat::WebP;
  }

  public function scrub(BinaryFile $source, BinaryFile $target, ?int $orientation): void {
    $signature = $source->bytes(4);
    $end = \min($source->littleEndian(4) + self::PREAMBLE, $source->size());

    if ($signature !== 'RIFF' || $source->bytes(4) !== 'WEBP') {
      throw new RuntimeException('Not a WebP file.');
    }

    $target->write("RIFF\0\0\0\0WEBP");
    $extended = false;

    while ($source->position() + self::PREAMBLE <= $end) {
      $type = $source->bytes(4);
      $length = $source->littleEndian(4);
      $next = $source->position() + $length + $length % 2;

      if ($type === 'VP8X') {
        if ($length !== self::EXTENDED_LENGTH) {
          throw new RuntimeException('Invalid size of the WebP header.');
        }

        $extended = true;
        $flags = $this->flags(\ord($source->bytes(1)), $orientation);
        $this->writeChunk($target, $type, \pack('C', $flags) . $source->bytes($length - 1));
      } elseif (\in_array($type, self::RENDERING_CHUNKS, true)) {
        $target->write($type . \pack('V', $length));
        $source->copyTo($target, $length);
        $target->write(\str_repeat("\0", $length % 2));
      }

      $source->seek($next);
    }

    if ($extended && $orientation !== null) {
      $this->writeChunk($target, 'EXIF', OrientationTag::encode($orientation));
    }

    $size = $target->position() - self::PREAMBLE;
    $target->seek(4);
    $target->write(\pack('V', $size));
  }

  private function flags(int $flags, ?int $orientation): int {
    $flags &= ~(self::EXIF_FLAG | self::XMP_FLAG);

    if ($orientation === null) {
      return $flags;
    }

    return $flags | self::EXIF_FLAG;
  }

  private function writeChunk(BinaryFile $target, string $type, string $data): void {
    $length = \strlen($data);
    $target->write($type . \pack('V', $length) . $data . \str_repeat("\0", $length % 2));
  }
}
