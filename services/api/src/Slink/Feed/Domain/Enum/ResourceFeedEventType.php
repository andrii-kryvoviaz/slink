<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Enum;

enum ResourceFeedEventType: string {
  case Added = 'resource_added';
  case Updated = 'resource_updated';
  case Removed = 'resource_removed';
}
