<?php

declare(strict_types=1);

namespace Slink\Tag\Domain\Exception;

use Slink\Shared\Domain\Exception\ForbiddenException;

final class TagAccessDeniedException extends ForbiddenException {
  public function __construct() {
    parent::__construct('You can only access your own tags');
  }
}
