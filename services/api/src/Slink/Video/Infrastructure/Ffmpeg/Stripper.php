<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Ffmpeg;

use Slink\Media\Domain\Format\VideoFormat;
use Slink\Shared\Domain\FileSystem\Checksum;
use Slink\Video\Domain\Exception\UnreadableVideoException;
use Slink\Video\Domain\Service\StripperInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Exception\ExceptionInterface;

#[AsAlias(StripperInterface::class)]
final readonly class Stripper implements StripperInterface {
  public function __construct(private Ffmpeg $ffmpeg) {
  }

  public function strip(string $path, VideoFormat $format): Checksum {
    $target = $path . '.' . $format->value;
    $filesystem = new Filesystem();
    $input = Input::of($path);

    try {
      $this->ffmpeg->run($input, [
        '-map', '0:V?',
        '-map', '0:a?',
        '-map_metadata', '-1',
        '-map_chapters', '-1',
        '-c', 'copy',
        '-copyinkf',
        '-fflags', '+bitexact',
        '-f', Container::of($format)->muxer,
        $target,
      ], timeout: $input->timeout());
    } catch (ExceptionInterface) {
      $filesystem->remove($target);

      throw new UnreadableVideoException();
    }

    $filesystem->rename($target, $path, overwrite: true);
    \clearstatcache(true, $path);

    return Checksum::ofFile($path);
  }
}
