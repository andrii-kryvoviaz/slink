<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Event;

use Slink\Media\Domain\Enum\License;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class MediaLicenseWasUpdated {
  public function __construct(
    public ID $id,
    public ?License $license,
  ) {
  }
}
