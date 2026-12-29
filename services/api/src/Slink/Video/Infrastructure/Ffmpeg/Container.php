<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Ffmpeg;

use Slink\Media\Domain\Format\VideoFormat;

final readonly class Container {
  private function __construct(
    public string $muxer,
    public string $demuxer,
  ) {
  }

  public static function of(VideoFormat $format): self {
    return match ($format) {
      VideoFormat::MP4 => new self('mp4', 'mov'),
      VideoFormat::WebM => new self('webm', 'matroska'),
      VideoFormat::MOV => new self('mov', 'mov'),
      VideoFormat::MKV => new self('matroska', 'matroska'),
    };
  }

  /**
   * @return list<string>
   */
  public static function demuxers(): array {
    return \array_values(\array_unique(\array_map(
      static fn (VideoFormat $format): string => self::of($format)->demuxer,
      VideoFormat::cases(),
    )));
  }
}
