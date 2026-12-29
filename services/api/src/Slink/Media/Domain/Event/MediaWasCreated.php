<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Event;

use Slink\Media\Domain\Enum\License;
use Slink\Resource\Domain\Enum\ResourceType;
use Slink\Media\Domain\ValueObject\MediaAttributes;
use Slink\Media\Domain\ValueObject\MediaMetadata;
use Slink\Shared\Domain\ValueObject\Date\DateTime;
use Slink\Shared\Domain\ValueObject\ID;

final readonly class MediaWasCreated {
  /**
   * @param ID $id
   * @param ID|null $userId
   * @param MediaAttributes $attributes
   * @param ResourceType $type
   * @param DateTime $createdAt
   * @param MediaMetadata|null $metadata
   * @param License|null $license
   */
  public function __construct(
    public ID $id,
    public ?ID $userId,
    public MediaAttributes $attributes,
    public ResourceType $type,
    public DateTime $createdAt,
    public ?MediaMetadata $metadata = null,
    public ?License $license = null,
  ) {
  }
}
