<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

use Slink\Media\Domain\Service\MediaContentTransformerInterface;

final class TransformerlessKernel extends UnpluggedKernel {
  #[\Override]
  protected function plugPoint(): string {
    return MediaContentTransformerInterface::class;
  }
}
