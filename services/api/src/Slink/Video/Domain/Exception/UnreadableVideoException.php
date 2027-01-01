<?php

declare(strict_types=1);

namespace Slink\Video\Domain\Exception;

use Slink\Shared\Domain\Exception\SpecificationException;

final class UnreadableVideoException extends SpecificationException {
  public function __construct() {
    parent::__construct('This video could not be read. It may be damaged or incomplete.');
  }

  public function getProperty(): string {
    return 'file';
  }
}
