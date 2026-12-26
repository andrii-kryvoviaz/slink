<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Enum;

enum ResourceType: string {
  case Image = 'image';
  case Video = 'video';
  case Collection = 'collection';
}
