<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Ffmpeg;

use Slink\Media\Domain\ValueObject\Dimensions;
use Slink\Video\Domain\Exception\NoVideoStreamException;
use Slink\Video\Domain\Exception\UnreadableVideoException;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

final readonly class Ffprobe {
  /**
   * @throws RuntimeException
   * @throws \InvalidArgumentException
   * @throws \JsonException
   * @throws NoVideoStreamException
   */
  public function dimensions(File $file): Dimensions {
    $output = $this->process(
      $file,
      '-select_streams', 'V:0',
      '-show_entries', 'stream=width,height,sample_aspect_ratio:stream_side_data=rotation',
      '-print_format', 'json',
    )->mustRun()->getOutput();

    /** @var array{streams?: list<array{width?: int, height?: int, sample_aspect_ratio?: string, side_data_list?: list<array{rotation?: int}>}>} $report */
    $report = \json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    $stream = $report['streams'][0] ?? throw new NoVideoStreamException();
    $width = $stream['width'] ?? 0;
    $height = $stream['height'] ?? 0;
    $ratio = Pixel::ratio($stream['sample_aspect_ratio'] ?? '', $width, $height);
    $rotations = \array_column($stream['side_data_list'] ?? [], 'rotation');

    return new Dimensions((int) \round($width * $ratio), $height)->turned($rotations[0] ?? 0);
  }

  /**
   * @throws RuntimeException
   * @throws UnreadableVideoException
   */
  public function duration(File $file): float {
    $duration = $this->container($file) ?? $this->packets($file);

    if ($duration === null || $duration < 0) {
      throw new UnreadableVideoException();
    }

    return $duration;
  }

  private function container(File $file): ?float {
    $duration = $this->process(
      $file,
      '-show_entries', 'format=duration',
      '-print_format', 'csv=p=0',
    )->mustRun()->getOutput();

    if (!\is_numeric($duration)) {
      return null;
    }

    return (float) $duration;
  }

  private function packets(File $file): ?float {
    $process = $this->process(
      $file,
      '-select_streams', 'V:0',
      '-show_entries', 'packet=pts_time,duration_time',
      '-print_format', 'csv=p=0',
    );
    $end = null;

    foreach ($this->lines($process) as $packet) {
      [$start, $length] = [...\explode(',', $packet), ''];

      if (\is_numeric($start)) {
        $end = \max($end, (float) $start + (float) $length);
      }
    }

    return $end;
  }

  /**
   * @return iterable<string>
   */
  private function lines(Process $process): iterable {
    $process->start();
    $rest = '';

    foreach ($process->getIterator(Process::ITER_SKIP_ERR) as $output) {
      $lines = \explode("\n", $rest . $output);
      $rest = \array_pop($lines);

      yield from $lines;
    }

    if (!$process->isSuccessful()) {
      throw new ProcessFailedException($process);
    }
  }

  private function process(File $file, string ...$entries): Process {
    $input = Input::of($file->getPathname());

    return new Process(['ffprobe', '-v', 'error', ...$input->arguments(), ...$entries], timeout: 30);
  }
}
