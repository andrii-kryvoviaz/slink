<?php

declare(strict_types=1);

namespace Slink\Collection\Domain\Exception;

use Slink\Shared\Domain\Exception\ForbiddenException;

final class CollectionAccessDeniedException extends ForbiddenException {
  public function __construct() {
    parent::__construct('You can only access your own collections');
  }
}
