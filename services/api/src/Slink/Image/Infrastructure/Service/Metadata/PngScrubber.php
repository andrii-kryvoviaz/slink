<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service\Metadata;

use RuntimeException;
use Slink\Media\Domain\Format\ImageFormat;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('image.metadata_scrubber')]
final class PngScrubber implements MetadataScrubber {
  private const string SIGNATURE = "\x89PNG\r\n\x1a\n";
  private const int PREAMBLE = 8;
  private const int CHECKSUM = 4;

  private const array PIXEL_CHUNKS = ['IDAT', 'fdAT'];
  private const array RENDERING_CHUNKS = [
    'IHDR', 'PLTE', ...self::PIXEL_CHUNKS,
    'tRNS', 'cHRM', 'gAMA', 'iCCP', 'sBIT', 'sRGB', 'cICP', 'mDCV', 'cLLI',
    'bKGD', 'hIST', 'pHYs', 'sPLT', 'acTL', 'fcTL',
  ];

  public function format(): ImageFormat {
    return ImageFormat::PNG;
  }

  public function scrub(BinaryFile $source, BinaryFile $target, ?int $orientation): void {
    if ($source->bytes(\strlen(self::SIGNATURE)) !== self::SIGNATURE) {
      throw new RuntimeException('Not a PNG file.');
    }

    $target->write(self::SIGNATURE);
    $drawn = false;

    while ($source->remaining() >= self::PREAMBLE) {
      $length = $source->bigEndian(4);
      $type = $source->bytes(4);
      $size = $length + self::CHECKSUM;
      $drawn = $drawn || $type === 'IDAT';

      if ($type === 'IEND') {
        break;
      }

      if ($size > $source->remaining()) {
        if (\in_array($type, self::PIXEL_CHUNKS, true)) {
          $this->copyCutChunk($source, $target, $type, \min($length, $source->remaining()));
        }

        break;
      }

      if (\in_array($type, self::RENDERING_CHUNKS, true)) {
        $target->write(\pack('N', $length) . $type);
        $source->copyTo($target, $size);
      } else {
        $source->skip($size);
      }

      if ($type === 'IHDR' && $orientation !== null) {
        $target->write($this->chunk('eXIf', OrientationTag::encode($orientation)));
      }
    }

    if (!$drawn) {
      throw new RuntimeException('No image data in the PNG file.');
    }

    $target->write($this->chunk('IEND', ''));
  }

  private function copyCutChunk(BinaryFile $source, BinaryFile $target, string $type, int $length): void {
    $target->write(\pack('N', $length) . $type);
    $checksum = \hash_init('crc32b');
    \hash_update($checksum, $type);

    foreach ($source->blocks($length) as $block) {
      \hash_update($checksum, $block);
      $target->write($block);
    }

    $target->write(\hash_final($checksum, true));
  }

  private function chunk(string $type, string $data): string {
    return \pack('N', \strlen($data)) . $type . $data . \pack('N', \crc32($type . $data));
  }
}
