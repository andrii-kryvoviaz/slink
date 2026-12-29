<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Event;

use Slink\Shared\Domain\ValueObject\ID;

final readonly class MediaWasDeleted {
  public function __construct(
    public ID $id,
    public bool $preserveOnDisk,
  ) {
  }
}