<?php

declare(strict_types=1);

namespace Slink\Video\Domain\Exception;

use Slink\Shared\Domain\Exception\SpecificationException;

final class NoVideoStreamException extends SpecificationException {
  public function __construct() {
    parent::__construct('This file has no video stream.');
  }

  public function getProperty(): string {
    return 'file';
  }
}
