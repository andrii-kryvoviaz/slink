<?php

declare(strict_types=1);

namespace Slink\Image\Infrastructure\Message;

use Slink\Image\Domain\Enum\ImageFeedEventType;
use Slink\Resource\Domain\Enum\ResourceType;

final readonly class ImageFeedChanged {
  public function __construct(
    public string $resourceId,
    public ResourceType $resourceType,
    public ImageFeedEventType $eventType,
  ) {
  }
}
