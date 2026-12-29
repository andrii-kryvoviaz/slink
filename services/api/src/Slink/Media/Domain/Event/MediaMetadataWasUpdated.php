<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Event;

use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class MediaMetadataWasUpdated {
  public function __construct(
    public ID            $id,
    public MediaMetadata $metadata
  ) {
  }
}