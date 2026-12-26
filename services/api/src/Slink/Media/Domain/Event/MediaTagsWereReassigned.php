<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Event;

use Slink\Media\Domain\ValueObject\TagSet;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class MediaTagsWereReassigned {
  public function __construct(
    public ID $mediaId,
    public TagSet $tags,
    public ID $userId,
  ) {}
}
