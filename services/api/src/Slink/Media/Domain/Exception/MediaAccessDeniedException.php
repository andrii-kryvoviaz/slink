<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Exception;

use Slink\Shared\Domain\Exception\ForbiddenException;

final class MediaAccessDeniedException extends ForbiddenException {
  public function __construct() {
    parent::__construct('You can only change your own media');
  }
}