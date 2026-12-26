<?php

declare(strict_types=1);

namespace Slink\Feed\Domain\Exception;

use Slink\Shared\Domain\Exception\InvalidArgumentException;

final class NestingException extends InvalidArgumentException {
  public function __construct() {
    parent::__construct('A group cannot hold another group.', 'feed');
  }
}
