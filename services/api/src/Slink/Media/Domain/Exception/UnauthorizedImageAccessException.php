<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Exception;

use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;

final class UnauthorizedImageAccessException extends ForbiddenException {
  public function __construct(ID $imageId, ID $userId) {
    parent::__construct(
      sprintf('User %s is not authorized to access image %s', $userId->toString(), $imageId->toString())
    );
  }
}