<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Ffmpeg;

use Slink\Media\Domain\Enum\Poster;
use Slink\Media\Domain\Format\Format;
use Slink\Media\Domain\Format\VideoFormat;
use Slink\Media\Domain\Service\MediaAnalyzerInterface;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Video\Domain\Exception\NoVideoStreamException;
use Slink\Video\Domain\Exception\UnreadableVideoException;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Process\Exception\RuntimeException;

#[AsTaggedItem(VideoFormat::class)]
final readonly class VideoAnalyzer implements MediaAnalyzerInterface {
  public function __construct(private Ffprobe $ffprobe) {
  }

  /**
   * @throws NoVideoStreamException
   * @throws UnreadableVideoException
   */
  public function analyze(File $file, Format $format): Video {
    try {
      return new Video(
        $this->ffprobe->dimensions($file),
        \round($this->ffprobe->duration($file), 3),
        Poster::Pending,
      );
    } catch (RuntimeException|\InvalidArgumentException|\JsonException) {
      throw new UnreadableVideoException();
    }
  }
}
