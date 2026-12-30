<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Event;

use Slink\Media\Domain\Enum\Poster;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class MediaPosterWasUpdated {
  public function __construct(
    public ID $id,
    public Poster $poster,
  ) {
  }
}
