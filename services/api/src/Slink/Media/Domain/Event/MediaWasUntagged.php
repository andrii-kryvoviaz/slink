<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Event;

use Slink\Shared\Domain\ValueObject\ID;

final readonly class MediaWasUntagged {
  public function __construct(
    public ID $mediaId,
    public ID $tagId,
    public ID $userId,
  ) {}
}