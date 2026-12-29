<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

use Slink\Feed\Domain\Feed;
use Slink\Resource\Domain\Resource;
use Slink\Resource\Infrastructure\ReadModel\View\ResourceView;

final readonly class FeedAccessContext {
  public function __construct(
    public Feed $feed,
    public ?Resource $resource = null,
    public ?Resource $collection = null,
  ) {
  }

  public static function of(Feed $feed, ?ResourceView $resource = null, ?ResourceView $collection = null): self {
    return new self($feed->rootFeed(), $resource?->toResource(), $collection?->toResource());
  }
}
