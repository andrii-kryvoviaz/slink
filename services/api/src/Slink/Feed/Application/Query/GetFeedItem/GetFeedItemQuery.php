<?php

declare(strict_types=1);

namespace Slink\Feed\Application\Query\GetFeedItem;

use Slink\Shared\Application\Query\QueryInterface;
use Slink\Shared\Infrastructure\MessageBus\EnvelopedMessage;

final readonly class GetFeedItemQuery implements QueryInterface {
  use EnvelopedMessage;

  public function __construct(
    private string $feedId,
    private string $resourceId,
  ) {
  }

  public function getFeedId(): string {
    return $this->feedId;
  }

  public function getResourceId(): string {
    return $this->resourceId;
  }
}
