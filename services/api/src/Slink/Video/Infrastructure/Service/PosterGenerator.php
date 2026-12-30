<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Service;

use Slink\Image\Domain\Service\ImageProcessorInterface;
use Slink\Image\Domain\ValueObject\Operation\Cover;
use Slink\Media\Application\Service\Workspace;
use Slink\Media\Domain\Format\ImageFormat;
use Slink\Media\Domain\ValueObject\Video;
use Slink\Shared\Domain\FileSystem\FileSource;
use Slink\Shared\Domain\FileSystem\FileStream;
use Slink\Shared\Domain\FileSystem\Storage\Key;
use Slink\Shared\Domain\FileSystem\Storage\StorageInterface;
use Slink\Video\Domain\Service\FrameExtractorInterface;
use Symfony\Component\HttpFoundation\File\File;

final readonly class PosterGenerator {
  private const float MOMENT = 0.1;

  public function __construct(
    private StorageInterface $storage,
    private FrameExtractorInterface $frames,
    private ImageProcessorInterface $images,
  ) {
  }

  /**
   * @return string|null null when the video has no usable frame
   */
  public function generate(Key $original, Video $video): ?string {
    return Workspace::within(function (string $workspace) use ($original, $video): ?string {
      $frame = $workspace . '/frame.png';

      if (!$this->extract($this->fetch($original, $workspace), $video, $frame)) {
        return null;
      }

      return $this->encode($frame, $video);
    });
  }

  private function fetch(Key $original, string $workspace): File {
    $stream = $this->storage->files()->stream($original);
    $path = $stream->path();

    if ($path === null) {
      return $this->download($stream, $workspace . '/' . $original->toString());
    }

    $stream->close();

    return new File($path);
  }

  private function download(FileStream $stream, string $path): File {
    $target = \fopen($path, 'wb') ?: throw new \RuntimeException('The poster workspace cannot be written.');

    try {
      if ($stream->copyTo($target, 0, $stream->size()) !== $stream->size()) {
        throw new \RuntimeException('The original of the video was not read in full.');
      }
    } finally {
      \fclose($target);
      $stream->close();
    }

    return new File($path);
  }

  private function extract(File $file, Video $video, string $target): bool {
    if ($this->frames->extract($file, $target, $video->duration() * self::MOMENT) || $this->frames->extract($file, $target)) {
      return true;
    }

    \clearstatcache(true, $file->getPathname());

    if (!\is_file($file->getPathname())) {
      throw new \RuntimeException('The original of the video is gone.');
    }

    return false;
  }

  private function encode(string $frame, Video $video): string {
    $size = new Cover($video->dimensions(), true);

    return $this->images->process(FileSource::fromLocalPath($frame), [$size], ImageFormat::WebP);
  }
}
