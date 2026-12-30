<?php

declare(strict_types=1);

namespace Slink\Video\Infrastructure\Message;

use Slink\Media\Domain\Enum\Poster;
use Symfony\Component\Messenger\Attribute\AsMessage;

#[AsMessage('feed')]
final readonly class PosterUpdated {
  public function __construct(
    public string $id,
    public Poster $poster,
  ) {
  }
}
