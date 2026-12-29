<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Event;

use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class MediaAttributesWasUpdated {
  /**
   * @param ID $id
   * @param MediaAttributes $attributes
   */
  public function __construct(
    public ID $id,
    public MediaAttributes $attributes,
  ) {
  }
}