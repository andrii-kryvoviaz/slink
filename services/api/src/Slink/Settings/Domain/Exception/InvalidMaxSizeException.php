<?php

declare(strict_types=1);

namespace Slink\Settings\Domain\Exception;

use Slink\Shared\Domain\Exception\SpecificationException;

class InvalidMaxSizeException extends SpecificationException {
  public function __construct(string $message = 'Invalid maximum file size') {
    parent::__construct($message);
  }
  
  function getProperty(): string {
    return 'media.maxSize';
  }
}