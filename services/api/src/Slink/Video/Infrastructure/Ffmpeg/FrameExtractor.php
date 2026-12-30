<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Ffmpeg;

use Slink\Video\Domain\Exception\UnextractablePosterException;
use Slink\Video\Domain\Service\FrameExtractorInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

#[AsAlias(FrameExtractorInterface::class)]
final readonly class FrameExtractor implements FrameExtractorInterface {
  private const string THUMBNAIL = 'scale=320:320:force_original_aspect_ratio=decrease,thumbnail,metadata=mode=add:key=pick:value=1,metadata=mode=print:key=pick:file=-';

  public function __construct(private Ffmpeg $ffmpeg) {
  }

  public function extract(File $file, string $target, ?float $moment = null): bool {
    try {
      return $this->draw(Input::of($file->getPathname())->decoded(), $target, $moment);
    } catch (ProcessStartFailedException|ProcessSignaledException|ProcessTimedOutException) {
      throw new UnextractablePosterException();
    } catch (ProcessFailedException $failure) {
      if (ExitCode::tryFrom((int) $failure->getProcess()->getExitCode()) !== null) {
        throw new UnextractablePosterException();
      }

      return false;
    }
  }

  private function draw(Input $input, string $target, ?float $moment): bool {
    if ($moment === null) {
      return $this->save($input, Pixel::SQUARE, $target);
    }

    $input = $input->at($moment);
    $pts = $this->thumbnail($input);

    if ($pts === null) {
      return false;
    }

    return $this->save($input, 'select=gte(pts\,' . $pts . '),' . Pixel::SQUARE, $target);
  }

  private function thumbnail(Input $input): ?string {
    $metadata = $this->ffmpeg->run($input, [
      '-map', '0:V:0',
      '-vf', self::THUMBNAIL,
      '-frames:v', '1',
      '-f', 'null', '-',
    ]);

    if (\preg_match('/\bpts:(\d+)/', $metadata, $found) !== 1) {
      return null;
    }

    return $found[1];
  }

  private function save(Input $input, string $filters, string $target): bool {
    $this->ffmpeg->run($input, [
      '-map', '0:V:0',
      '-vf', $filters,
      '-frames:v', '1',
      '-f', 'image2pipe',
      '-c:v', 'png',
      $target,
    ]);
    \clearstatcache(true, $target);

    if (!\is_file($target)) {
      throw new UnextractablePosterException();
    }

    return \filesize($target) > 0;
  }
}
