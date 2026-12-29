<?php

declare(strict_types=1);

namespace Slink\Share\Domain\Exception;

use Slink\Shared\Domain\Exception\ForbiddenException;

final class ShareAccessDeniedException extends ForbiddenException {
  public function __construct() {
    parent::__construct('You can only modify your own shares');
  }
}
