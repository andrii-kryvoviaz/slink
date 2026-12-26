<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Exception;

final class UndeterminableExtensionException extends \RuntimeException {
  public function __construct() {
    parent::__construct('Unable to determine image file extension.');
  }
}
