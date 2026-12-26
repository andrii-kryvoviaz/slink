<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Enum;

enum ImageFeedEventType: string {
  case Added = 'resource_added';
  case Updated = 'resource_updated';
  case Removed = 'resource_removed';
}
