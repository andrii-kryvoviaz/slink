<?php

declare(strict_types=1);

namespace Slink\Image\Domain\Exception;

use Slink\Shared\Domain\Exception\SpecificationException;

final class UnstrippableImageException extends SpecificationException {
  public function __construct() {
    parent::__construct('The metadata of this image could not be removed. The file may be damaged.');
  }

  public function getProperty(): string {
    return 'image';
  }
}
