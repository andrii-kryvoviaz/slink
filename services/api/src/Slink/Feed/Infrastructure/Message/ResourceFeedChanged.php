<?php

declare(strict_types=1);

namespace Slink\Feed\Infrastructure\Message;

use Slink\Feed\Domain\Enum\ResourceFeedEventType;
use Slink\Resource\Domain\Enum\ResourceType;

final readonly class ResourceFeedChanged {
  public function __construct(
    public string $resourceId,
    public ResourceType $resourceType,
    public ResourceFeedEventType $eventType,
  ) {
  }
}
