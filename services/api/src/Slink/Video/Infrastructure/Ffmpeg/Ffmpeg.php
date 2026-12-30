<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Ffmpeg;

use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

final readonly class Ffmpeg {
  /**
   * @param list<string> $output
   * @throws RuntimeException
   */
  public function run(Input $input, array $output, int $timeout = 30): string {
    $command = ['ffmpeg', '-v', 'error', '-y', ...$input->arguments(), ...$output];

    return new Process($command, timeout: $timeout)->mustRun()->getOutput();
  }
}
