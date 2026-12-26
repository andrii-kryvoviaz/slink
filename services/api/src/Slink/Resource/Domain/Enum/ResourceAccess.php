<?php

declare(strict_types=1);

namespace Slink\Resource\Domain\Enum;

enum ResourceAccess: string {
  case View = 'resource.view';
  case Detail = 'resource.detail';
  case Original = 'resource.original';
  case Edit = 'resource.edit';
  case Delete = 'resource.delete';
  case Tag = 'resource.tag';
  case ManageItems = 'resource.manage_items';
  case Moderate = 'resource.moderate';
}
