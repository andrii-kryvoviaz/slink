<?php

declare(strict_types=1);

namespace Slink\Comment\Domain\Exception;

use Slink\Shared\Domain\Exception\InvalidArgumentException;

final class InvalidReferenceException extends InvalidArgumentException {
  public function __construct() {
    parent::__construct('Referenced comment does not belong to this image', 'referencedCommentId');
  }
}
