<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Enum;

enum FeedType: string {
  case Explore = 'explore';
  case Collection = 'collection';
  case Group = 'group';
}
