<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Enum;

enum FeedAccess: string {
  case View = 'feed.view';
  case Add = 'feed.add';
  case Remove = 'feed.remove';
  case Arrange = 'feed.arrange';
}
