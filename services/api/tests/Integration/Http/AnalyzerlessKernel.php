<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Media\Domain\Service\MediaAnalyzerInterface;

final class AnalyzerlessKernel extends UnpluggedKernel {
  #[\Override]
  protected function plugPoint(): string {
    return MediaAnalyzerInterface::class;
  }
}
