<?php

declare(strict_types=1);

namespace Slink\Bookmark\Domain\Exception;

use Slink\Shared\Domain\Exception\SpecificationException;

final class PrivateBookmarkException extends SpecificationException {
  public function __construct() {
    parent::__construct('Cannot bookmark private media');
  }

  public function getProperty(): string {
    return 'mediaId';
  }
}
