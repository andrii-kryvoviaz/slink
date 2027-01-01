<?php

declare(strict_types=1);

namespace Slink\Media\Domain\Exception;

use Slink\Shared\Domain\Exception\SpecificationException;

final class UnreadableImageException extends SpecificationException {
  public function __construct() {
    parent::__construct('This image could not be read. It may be damaged or incomplete.');
  }

  public function getProperty(): string {
    return 'file';
  }
}
