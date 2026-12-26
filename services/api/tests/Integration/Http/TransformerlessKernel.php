<?php

declare(strict_types=1);

namespace Tests\Integration\Http;

final class TransformerlessKernel extends UnpluggedKernel {
  #[\Override]
  protected function plugPoint(): string {
    return 'Slink\\Media\\Domain\\Service\\MediaContentTransformerInterface';
  }
}
