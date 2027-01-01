<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Message;

use Symfony\Component\Messenger\Attribute\AsMessage;

#[AsMessage('posters')]
final readonly class PosterRequested {
  public function __construct(
    public string $id,
  ) {
  }
}
