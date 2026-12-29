<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Service\Metadata;

use RuntimeException;
use Slink\Media\Domain\Format\ImageFormat;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('image.metadata_scrubber')]
final class AvifScrubber implements MetadataScrubber {
  private const int PREAMBLE = 8;
  private const int MAX_SPANS = 1024;
  private const string UNUSED = 'free';
  private const array CONTAINERS = ['moov', 'trak'];
  private const array METADATA_BOXES = ['udta', 'uuid'];
  private const array METADATA_ITEMS = ['Exif', 'mime', 'uri '];

  public function format(): ImageFormat {
    return ImageFormat::AVIF;
  }

  public function scrub(BinaryFile $source, BinaryFile $target, ?int $orientation): void {
    $size = $this->contentSize($source);
    $source->seek(0);
    $source->copyTo($target, $size);

    $spans = [];
    foreach ($this->metadataSpans($target, 0, $size, self::CONTAINERS) as $span) {
      $spans[] = $span;

      if (\count($spans) > self::MAX_SPANS) {
        throw new RuntimeException('Too many metadata locations.');
      }
    }

    \usort($spans, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

    $cursor = 0;
    foreach ($spans as [$start, $end]) {
      $start = \max($start, $cursor);
      $end = \min($end, $size);
      $target->blank($start, $end - $start);
      $cursor = \max($end, $cursor);
    }
  }

  private function contentSize(BinaryFile $file): int {
    $size = $file->size();
    $end = 0;

    while (($box = $this->box($file, $end, $size)) !== null) {
      $end = $box[3];
    }

    if ($end === 0) {
      throw new RuntimeException('Not an AVIF file.');
    }

    return $end;
  }

  /**
   * @param list<string> $containers
   * @return iterable<array{int, int}>
   */
  private function metadataSpans(BinaryFile $file, int $start, int $end, array $containers): iterable {
    foreach ($this->boxes($file, $start, $end) as [$type, $header, $body, $next]) {
      if ($type === 'meta') {
        yield from $this->itemSpans($file, $body + 4, $next);
      } elseif (\in_array($type, self::METADATA_BOXES, true)) {
        $this->retire($file, $header + 4);
        yield [$body, $next];
      } elseif ($containers !== [] && $type === $containers[0]) {
        yield from $this->metadataSpans($file, $body, $next, \array_slice($containers, 1));
      }
    }
  }

  /**
   * @return iterable<array{string, int, int, int}>
   */
  private function boxes(BinaryFile $file, int $start, int $end): iterable {
    while ($start + self::PREAMBLE <= $end) {
      $box = $this->box($file, $start, $end);

      if ($box === null) {
        throw new RuntimeException('Invalid AVIF box.');
      }

      yield $box;

      $start = $box[3];
    }
  }

  /**
   * @return array{string, int, int, int}|null
   */
  private function box(BinaryFile $file, int $start, int $end): ?array {
    if ($start + self::PREAMBLE > $end) {
      return null;
    }

    $file->seek($start);
    $size = $file->bigEndian(4);
    $type = $file->bytes(4);

    if ($size === 1 && $file->remaining() >= 8) {
      $size = $file->bigEndian(8);
    } elseif ($size === 0) {
      $size = $end - $start;
    }

    $body = $file->position();
    $next = $start + $size;

    if ($type === 'mdat' && $next > $end) {
      $next = $end;
    }

    if ($next < $body || $next > $end) {
      return null;
    }

    return [$type, $start, $body, $next];
  }

  /**
   * @return iterable<array{int, int}>
   */
  private function itemSpans(BinaryFile $file, int $start, int $end): iterable {
    $bodies = [];
    foreach ($this->boxes($file, $start, $end) as [$type, , $body]) {
      $bodies[$type] = $body;
    }

    if (!isset($bodies['iinf'], $bodies['iloc'])) {
      return [];
    }

    $items = $this->retireItems($file, $bodies['iinf'], $end);

    if ($items === []) {
      return [];
    }

    return $this->locate($file, $bodies['iloc'], $bodies['idat'] ?? null, $items);
  }

  /**
   * @return array<int, true>
   */
  private function retireItems(BinaryFile $file, int $body, int $end): array {
    $file->seek($body);
    $version = $file->bigEndian(4) >> 24;
    $file->skip($version === 0 ? 2 : 4);

    $items = [];
    foreach ($this->boxes($file, $file->position(), $end) as [$type, , $entry]) {
      if ($type !== 'infe') {
        break;
      }

      $file->seek($entry);
      $version = $file->bigEndian(4) >> 24;

      if ($version < 2) {
        continue;
      }

      $id = $file->bigEndian($version === 2 ? 2 : 4);
      $file->skip(2);
      $position = $file->position();

      if (\in_array($file->bytes(4), self::METADATA_ITEMS, true)) {
        $items[$id] = true;
        $this->retire($file, $position);
      }
    }

    return $items;
  }

  /**
   * @param array<int, true> $items
   * @return iterable<array{int, int}>
   */
  private function locate(BinaryFile $file, int $body, ?int $data, array $items): iterable {
    $file->seek($body);
    $version = $file->bigEndian(4) >> 24;
    $sizes = $file->bigEndian(2);
    $offsetSize = $sizes >> 12;
    $lengthSize = $sizes >> 8 & 0xF;
    $baseSize = $sizes >> 4 & 0xF;
    $indexSize = $version === 0 ? 0 : $sizes & 0xF;
    $wide = $version === 2 ? 4 : 2;

    for ($count = $file->bigEndian($wide); $count > 0; $count--) {
      $id = $file->bigEndian($wide);
      $construction = $version === 0 ? 0 : $file->bigEndian(2) & 0xF;
      $file->skip(2);
      $base = $file->bigEndian($baseSize);
      $extents = $file->bigEndian(2);

      if (!isset($items[$id])) {
        $file->skip($extents * ($indexSize + $offsetSize + $lengthSize));

        continue;
      }

      $origin = match ($construction) {
        0 => $base,
        1 => $data === null ? null : $data + $base,
        default => null,
      };

      for (; $extents > 0; $extents--) {
        $file->skip($indexSize);
        $offset = $file->bigEndian($offsetSize);
        $length = $file->bigEndian($lengthSize);

        if ($origin === null || $length === 0) {
          throw new RuntimeException('Unsupported metadata location.');
        }

        yield [$origin + $offset, $origin + $offset + $length];
      }
    }
  }

  private function retire(BinaryFile $file, int $position): void {
    $file->seek($position);
    $file->write(self::UNUSED);
  }
}
