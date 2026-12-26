<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\ValueObject;

use Slink\Feed\Domain\Feed;
use Slink\Resource\Domain\Resource;

final readonly class FeedAccessContext {
  public function __construct(
    public Feed $feed,
    public ?Resource $resource = null,
  ) {
  }
}
