<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Exception;

use Slink\Shared\Domain\Exception\ForbiddenException;
use Slink\Shared\Domain\ValueObject\ID;

final class UnauthorizedTagAccessException extends ForbiddenException {
  public function __construct(ID $tagId, ID $userId) {
    parent::__construct(
      sprintf('User %s is not authorized to use tag %s', $userId->toString(), $tagId->toString())
    );
  }
}